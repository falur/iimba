<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Telegram\EnterFromMiniApp;
use App\Actions\Telegram\LinkTelegramAccount;
use App\Data\Auth\LoginCodeVerificationRequestData;
use App\Data\Auth\LoginCodeVerificationResultData;
use App\Data\Telegram\MiniAppLaunchData;
use App\Data\Telegram\TelegramIdentityData;
use App\Enums\LoginCodeVerificationStatus;
use App\Models\LoginCode;
use App\Models\User;
use App\Support\MiniAppSession;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Session\Session;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Сверка кода входа и аутентификация. Успешный, просроченный и исчерпанный
 * одноразовые коды удаляются, а не помечаются: действующий код на адрес всегда один.
 *
 * Аккаунт с постоянным кодом идёт отдельной ветвью: одноразового кода на его
 * адресе не бывает, а перебор ограничивает часовой предел попыток на точке входа.
 */
final class VerifyLoginCode
{
    use AsAction;

    /** Сколько раз можно ошибиться, прежде чем код станет недействительным. */
    private const int MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly StatefulGuard $guard,
        private readonly Session $session,
        private readonly Hasher $hasher,
        private readonly MiniAppSession $miniAppSession,
        private readonly LinkTelegramAccount $linkTelegramAccount,
    ) {}

    public function handle(LoginCodeVerificationRequestData $data): LoginCodeVerificationResultData
    {
        $email = mb_strtolower(trim($data->email));
        $account = User::query()->where(column: 'email', operator: '=', value: $email)->first();

        if ($account instanceof User && $account->canLoginWithPermanentCode()) {
            return $this->verifyPermanentCode(account: $account, code: $data->code);
        }

        $loginCode = LoginCode::query()->where(column: 'email', operator: '=', value: $email)->first();

        if (! $loginCode instanceof LoginCode) {
            return LoginCodeVerificationResultData::of(LoginCodeVerificationStatus::Missing);
        }

        if ($loginCode->isExpired()) {
            $loginCode->delete();

            return LoginCodeVerificationResultData::of(LoginCodeVerificationStatus::Expired);
        }

        if ($loginCode->attempts >= self::MAX_ATTEMPTS) {
            $loginCode->delete();

            return LoginCodeVerificationResultData::of(LoginCodeVerificationStatus::AttemptsExhausted);
        }

        if (! $this->hasher->check(value: $data->code, hashedValue: $loginCode->code_hash)) {
            return $this->registerFailedAttempt($loginCode);
        }

        $loginCode->delete();

        return $this->authenticate($email);
    }

    /**
     * Неверный код тратит попытку. Пятая неверная попытка делает код недействительным.
     */
    private function registerFailedAttempt(LoginCode $loginCode): LoginCodeVerificationResultData
    {
        $loginCode->attempts++;
        $loginCode->save();

        if ($loginCode->attempts >= self::MAX_ATTEMPTS) {
            $loginCode->delete();

            return LoginCodeVerificationResultData::of(LoginCodeVerificationStatus::AttemptsExhausted);
        }

        return LoginCodeVerificationResultData::invalid(self::MAX_ATTEMPTS - $loginCode->attempts);
    }

    /**
     * Постоянный код: он не истекает и попытками не расходуется, поэтому отказ
     * ничего не меняет в записи аккаунта. Заблокированный аккаунт и несовпавший
     * код дают один и тот же итог — по нему нельзя узнать состояние аккаунта.
     */
    private function verifyPermanentCode(User $account, string $code): LoginCodeVerificationResultData
    {
        $matches = hash_equals(known_string: (string) $account->permanent_login_code, user_string: $code);

        if ($account->isBlocked() || ! $matches) {
            return LoginCodeVerificationResultData::of(LoginCodeVerificationStatus::PermanentCodeRejected);
        }

        return $this->login($account);
    }

    /**
     * Аккаунт находится по адресу или создаётся первым входом.
     */
    private function authenticate(string $email): LoginCodeVerificationResultData
    {
        $account = User::query()->where(column: 'email', operator: '=', value: $email)->first();

        if (! $account instanceof User) {
            $account = new User;
            $account->email = $email;
            $account->save();

        }

        return $this->login($account);
    }

    /**
     * Отметка входа и выдача сессии — общий конец обоих путей входа.
     */
    private function login(User $account): LoginCodeVerificationResultData
    {
        $account->email_verified_at = now();
        $account->last_login_at = now();
        $account->save();

        $this->guard->login(user: $account, remember: true);
        $this->session->regenerate();

        $this->linkTelegramIfLaunchedFromMiniApp($account);

        return LoginCodeVerificationResultData::authenticated();
    }

    /**
     * Вход, начатый во встроенном приложении Telegram, подключает его
     * к вошедшему аккаунту: до этой минуты подключать было не к чему.
     * Данные запуска из сессии стираются — второй раз они не понадобятся.
     */
    private function linkTelegramIfLaunchedFromMiniApp(User $account): void
    {
        $launch = $this->miniAppSession->launch();

        if (! $this->miniAppSession->isActive() || ! $launch instanceof MiniAppLaunchData) {
            return;
        }

        $this->linkTelegramAccount->handle(
            account: $account,
            identity: TelegramIdentityData::fromLaunch($launch),
            confirmationText: EnterFromMiniApp::CONFIRMATION_TEXT,
        );

        $this->miniAppSession->forgetLaunch();
    }
}

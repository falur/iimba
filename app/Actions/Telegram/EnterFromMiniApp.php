<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Data\Telegram\MiniAppEntryData;
use App\Data\Telegram\MiniAppEntryResultData;
use App\Data\Telegram\MiniAppLaunchData;
use App\Integrations\Contracts\MessengerProvider;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Support\MiniAppSession;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Contracts\Session\Session;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Вход в кабинет из встроенного приложения Telegram. Данные запуска приходят
 * в браузер якорем адреса и на сервер сами не попадают, поэтому страница
 * получает их у моста Telegram и передаёт сюда отдельным обращением.
 *
 * Отказ один на все причины: непрошедшая проверку подпись, просроченные данные
 * и заблокированный аккаунт отвечают одинаково — по ответу нельзя узнать
 * состояние аккаунта.
 *
 * Неподключённый Telegram вход не открывает: человек проходит обычный вход
 * по коду, а проверенные данные запуска ждут его завершения в сессии.
 */
final class EnterFromMiniApp
{
    use AsAction;

    /** Подтверждающее сообщение подключения, сделанного входом по коду. */
    public const string CONFIRMATION_TEXT = 'Аккаунт подключён. Сюда будут приходить сообщения о готовых генерациях.';

    public function __construct(
        private readonly MessengerProvider $messengerProvider,
        private readonly MiniAppSession $miniAppSession,
        private readonly StatefulGuard $guard,
        private readonly Session $session,
        private readonly UrlGenerator $urlGenerator,
    ) {}

    public function handle(MiniAppEntryData $data): MiniAppEntryResultData
    {
        $launch = $this->messengerProvider->verifyLaunchData($data->initData);

        if (! $launch instanceof MiniAppLaunchData) {
            return MiniAppEntryResultData::refused();
        }

        $telegramAccount = TelegramAccount::query()
            ->where(column: 'telegram_user_id', operator: '=', value: $launch->telegramUserId)
            ->first();

        if (! $telegramAccount instanceof TelegramAccount) {
            return $this->sendToLoginByCode($launch);
        }

        if ($telegramAccount->user->isBlocked()) {
            return MiniAppEntryResultData::refused();
        }

        return $this->enter(telegramAccount: $telegramAccount, launch: $launch, destination: $data->destination);
    }

    /**
     * Подключённый аккаунт входит сам. Имя и учётное имя обновляются на каждом
     * открытии: человек мог сменить их с прошлого раза.
     */
    private function enter(
        TelegramAccount $telegramAccount,
        MiniAppLaunchData $launch,
        ?string $destination,
    ): MiniAppEntryResultData {
        $telegramAccount->first_name = $launch->firstName;
        $telegramAccount->last_name = $launch->lastName;
        $telegramAccount->username = $launch->username;
        $telegramAccount->save();

        $account = $telegramAccount->user;
        $account->last_login_at = now();
        $account->save();

        $this->guard->login(user: $account, remember: true);
        $this->session->regenerate();

        $this->miniAppSession->markActive();
        $this->miniAppSession->forgetLaunch();

        return MiniAppEntryResultData::accepted($this->destinationFor(account: $account, destination: $destination));
    }

    /**
     * Неподключённый Telegram ведёт на обычный вход по коду. Проверенные данные
     * запуска ждут его завершения в сессии: подключать Telegram есть к чему
     * только после того, как аккаунт стал известен.
     */
    private function sendToLoginByCode(MiniAppLaunchData $launch): MiniAppEntryResultData
    {
        $this->miniAppSession->markActive();
        $this->miniAppSession->rememberLaunch($launch);

        return MiniAppEntryResultData::accepted($this->urlGenerator->route('login'));
    }

    /**
     * Куда уходит браузер: незаполненный профиль ведёт на свой шаг, а названный
     * адрес назначения — только заполнившего его.
     */
    private function destinationFor(User $account, ?string $destination): string
    {
        if (! $account->hasCompletedProfile()) {
            return $this->urlGenerator->route('profile');
        }

        if ($destination === null) {
            return $this->urlGenerator->route('app');
        }

        foreach (['/chats', '/images', '/video', '/audio'] as $formerPath) {
            if ($destination === $formerPath || str_starts_with(haystack: $destination, needle: $formerPath.'/') || str_starts_with(haystack: $destination, needle: $formerPath.'?')) {
                return '/app'.$destination;
            }
        }

        return $destination;
    }
}

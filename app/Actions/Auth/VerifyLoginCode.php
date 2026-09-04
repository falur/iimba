<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\LoginCodeVerificationRequestData;
use App\Data\Auth\LoginCodeVerificationResultData;
use App\Enums\LoginCodeVerificationStatus;
use App\Models\LoginCode;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Сверка одноразового кода и аутентификация. Успешный, просроченный и исчерпанный
 * коды удаляются, а не помечаются: действующий код на адрес всегда один.
 */
final class VerifyLoginCode
{
    use AsAction;

    /** Сколько раз можно ошибиться, прежде чем код станет недействительным. */
    private const int MAX_ATTEMPTS = 5;

    public function handle(LoginCodeVerificationRequestData $data): LoginCodeVerificationResultData
    {
        $email = mb_strtolower(trim($data->email));
        $loginCode = LoginCode::query()->where('email', $email)->first();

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

        if (! Hash::check($data->code, $loginCode->code_hash)) {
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

            Log::warning('Исчерпаны попытки ввода кода.', [
                'limit' => 'code_attempts',
            ]);

            return LoginCodeVerificationResultData::of(LoginCodeVerificationStatus::AttemptsExhausted);
        }

        return LoginCodeVerificationResultData::invalid(self::MAX_ATTEMPTS - $loginCode->attempts);
    }

    /**
     * Аккаунт находится по адресу или создаётся первым входом.
     */
    private function authenticate(string $email): LoginCodeVerificationResultData
    {
        $account = User::query()->where('email', $email)->first();

        if (! $account instanceof User) {
            $account = new User;
            $account->email = $email;
            $account->save();

            Log::info('Аккаунт создан первым входом.', [
                'user_id' => $account->getKey(),
            ]);
        }

        $account->email_verified_at = now();
        $account->last_login_at = now();
        $account->save();

        Auth::login($account, remember: true);
        session()->regenerate();

        Log::info('Выполнен вход по коду.', [
            'user_id' => $account->getKey(),
        ]);

        return LoginCodeVerificationResultData::authenticated();
    }
}

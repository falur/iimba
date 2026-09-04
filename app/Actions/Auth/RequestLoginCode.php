<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\LoginCodeIssueResultData;
use App\Data\Auth\LoginCodeRequestData;
use App\Mail\LoginCodeMail;
use App\Models\LoginCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Выдача одноразового кода входа: отменяет предыдущий код адреса, создаёт новый
 * и ставит письмо в очередь. Сама доставкой не занимается — способ доставки
 * меняется без изменения логики входа.
 */
final class RequestLoginCode
{
    use AsAction;

    /** Срок действия кода. */
    private const int LIFETIME_MINUTES = 10;

    /** Минимальный интервал между запросами кода на один адрес. */
    private const int RESEND_INTERVAL_SECONDS = 60;

    /** Сколько кодов можно получить с одного источника запросов за час. */
    private const int SOURCE_HOURLY_LIMIT = 10;

    public function handle(LoginCodeRequestData $data): LoginCodeIssueResultData
    {
        $email = mb_strtolower(trim($data->email));

        if (RateLimiter::tooManyAttempts($this->emailKey($email), 1)) {
            Log::warning('Запрос кода отклонён ограничением.', [
                'request_source' => $data->requestSource,
                'limit' => 'email_interval',
            ]);

            return LoginCodeIssueResultData::tooSoon(
                RateLimiter::availableIn($this->emailKey($email)),
            );
        }

        if (RateLimiter::tooManyAttempts($this->sourceKey($data->requestSource), self::SOURCE_HOURLY_LIMIT)) {
            Log::warning('Запрос кода отклонён ограничением.', [
                'request_source' => $data->requestSource,
                'limit' => 'source_hourly',
            ]);

            return LoginCodeIssueResultData::sourceLimited(
                RateLimiter::availableIn($this->sourceKey($data->requestSource)),
            );
        }

        RateLimiter::hit($this->emailKey($email), self::RESEND_INTERVAL_SECONDS);
        RateLimiter::hit($this->sourceKey($data->requestSource), CarbonImmutable::SECONDS_PER_MINUTE * CarbonImmutable::MINUTES_PER_HOUR);

        $account = User::query()->where('email', $email)->first();
        $code = $this->generateCode();
        $expiresAt = now()->addMinutes(self::LIFETIME_MINUTES);

        LoginCode::query()->where('email', $email)->delete();

        LoginCode::query()->create([
            'email' => $email,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => $expiresAt,
        ]);

        Log::info('Запрошен код входа.', [
            'user_id' => $account?->getKey(),
        ]);

        if ($account?->isBlocked() === true) {
            return LoginCodeIssueResultData::issued();
        }

        $this->queueMail($email, $code, CarbonImmutable::instance($expiresAt));

        return LoginCodeIssueResultData::issued();
    }

    /**
     * Постановка письма в очередь. Сбой очереди не отменяет созданный код:
     * человек повторит запрос, а причина сбоя останется в логе.
     */
    private function queueMail(string $email, string $code, CarbonImmutable $expiresAt): void
    {
        try {
            Mail::to($email)->queue(new LoginCodeMail($code, $expiresAt));
        } catch (Throwable $exception) {
            Log::error('Письмо с кодом не поставлено в очередь.', [
                'reason' => $exception::class,
            ]);
        }
    }

    /**
     * Шестизначный код с ведущими нулями.
     */
    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function emailKey(string $email): string
    {
        return 'login-code:email:'.sha1($email);
    }

    private function sourceKey(string $requestSource): string
    {
        return 'login-code:source:'.sha1($requestSource);
    }
}

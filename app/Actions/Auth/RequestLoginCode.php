<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\LoginCodeRequestData;
use App\Mail\LoginCodeMail;
use App\Models\LoginCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Mail\Mailer;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Выдача одноразового кода входа: отменяет предыдущий код адреса, создаёт новый
 * и ставит письмо в очередь. Сама доставкой не занимается — способ доставки
 * меняется без изменения логики входа. Частоту запросов ограничивает точка входа.
 *
 * Аккаунту с постоянным кодом одноразовый код не выдаётся: его адрес обычно
 * недоставляем, а вход идёт постоянным кодом администратора.
 */
final class RequestLoginCode
{
    use AsAction;

    /** Срок действия кода. */
    private const int LIFETIME_MINUTES = 10;

    public function __construct(
        private readonly Hasher $hasher,
        private readonly Mailer $mailer,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(LoginCodeRequestData $data): void
    {
        $email = mb_strtolower(trim($data->email));

        $account = User::query()->where(column: 'email', operator: '=', value: $email)->first();

        LoginCode::query()->where(column: 'email', operator: '=', value: $email)->delete();

        if ($account?->canLoginWithPermanentCode() === true) {
            return;
        }

        $code = $this->generateCode();
        $expiresAt = now()->addMinutes(self::LIFETIME_MINUTES);

        $loginCode = new LoginCode;
        $loginCode->email = $email;
        $loginCode->code_hash = $this->hasher->make($code);
        $loginCode->attempts = 0;
        $loginCode->expires_at = $expiresAt;
        $loginCode->save();

        if ($account?->isBlocked() === true) {
            return;
        }

        $this->queueMail(email: $email, code: $code, expiresAt: CarbonImmutable::instance($expiresAt));
    }

    /**
     * Постановка письма в очередь. Сбой очереди не отменяет созданный код:
     * человек повторит запрос, а причина сбоя останется в логе.
     */
    private function queueMail(string $email, string $code, CarbonImmutable $expiresAt): void
    {
        try {
            $this->mailer->to($email)->queue(new LoginCodeMail(code: $code, expiresAt: $expiresAt));
        } catch (Throwable $exception) {
            $this->logger->error(message: 'Письмо с кодом не поставлено в очередь.', context: [
                'reason' => $exception::class,
            ]);
        }
    }

    /**
     * Шестизначный код с ведущими нулями.
     */
    private function generateCode(): string
    {
        return str_pad(string: (string) random_int(min: 0, max: 999999), length: 6, pad_string: '0', pad_type: STR_PAD_LEFT);
    }
}

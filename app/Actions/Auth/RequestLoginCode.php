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

        $account = User::query()->where('email', $email)->first();
        $code = $this->generateCode();
        $expiresAt = now()->addMinutes(self::LIFETIME_MINUTES);

        LoginCode::query()->where('email', $email)->delete();

        LoginCode::query()->create([
            'email' => $email,
            'code_hash' => $this->hasher->make($code),
            'attempts' => 0,
            'expires_at' => $expiresAt,
        ]);

        if ($account?->isBlocked() === true) {
            return;
        }

        $this->queueMail($email, $code, CarbonImmutable::instance($expiresAt));
    }

    /**
     * Постановка письма в очередь. Сбой очереди не отменяет созданный код:
     * человек повторит запрос, а причина сбоя останется в логе.
     */
    private function queueMail(string $email, string $code, CarbonImmutable $expiresAt): void
    {
        try {
            $this->mailer->to($email)->queue(new LoginCodeMail($code, $expiresAt));
        } catch (Throwable $exception) {
            $this->logger->error('Письмо с кодом не поставлено в очередь.', [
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
}

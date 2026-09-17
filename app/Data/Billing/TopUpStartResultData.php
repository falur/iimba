<?php

declare(strict_types=1);

namespace App\Data\Billing;

use Spatie\LaravelData\Data;

/**
 * Итог запуска пополнения. Успех — адрес страницы оплаты, куда уходит браузер;
 * отказ провайдера баланс не двигает и историю операций не меняет: закрытый
 * отменой платёж виден только администратору.
 */
final class TopUpStartResultData extends Data
{
    public function __construct(
        public bool $isStarted,
        public ?int $paymentId = null,
        public ?string $confirmationUrl = null,
    ) {}

    public static function started(int $paymentId, string $confirmationUrl): self
    {
        return new self(isStarted: true, paymentId: $paymentId, confirmationUrl: $confirmationUrl);
    }

    /**
     * Провайдер не завёл платёж: пользователь остаётся в кабинете
     * с сообщением об ошибке.
     */
    public static function providerUnavailable(int $paymentId): self
    {
        return new self(isStarted: false, paymentId: $paymentId);
    }
}

<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\PaymentStatus;
use Spatie\LaravelData\Data;

/**
 * Ответ провайдера на создание платежа. Недоступность провайдера — состояние
 * ответа, а не исключение: кабинету достаточно узнать, есть ли адрес страницы
 * оплаты, чтобы либо увести туда пользователя, либо закрыть платёж отменой.
 */
final class PaymentCreationResultData extends Data
{
    /**
     * @param  string|null  $providerPaymentId  идентификатор платежа у провайдера
     * @param  string|null  $confirmationUrl  страница оплаты, куда уходит пользователь
     */
    public function __construct(
        public bool $isProviderAvailable,
        public ?string $providerPaymentId = null,
        public ?PaymentStatus $status = null,
        public ?string $confirmationUrl = null,
    ) {}

    public static function created(
        string $providerPaymentId,
        PaymentStatus $status,
        ?string $confirmationUrl,
    ): self {
        return new self(
            isProviderAvailable: true,
            providerPaymentId: $providerPaymentId,
            status: $status,
            confirmationUrl: $confirmationUrl,
        );
    }

    /**
     * Провайдер не ответил или ответил отказом: платёж сразу закрывается
     * отменой, баланс не меняется.
     */
    public static function providerUnavailable(): self
    {
        return new self(isProviderAvailable: false);
    }
}

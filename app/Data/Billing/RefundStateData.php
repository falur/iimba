<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\RefundStatus;
use Spatie\LaravelData\Data;

/**
 * Состояние возврата, полученное запросом к платёжному провайдеру.
 * Недоступность провайдера — такое же состояние ответа, а не исключение:
 * её одинаково обрабатывают обработчик уведомления и фоновая досверка.
 * Идентификатор платежа и сумма нужны возврату, начатому на стороне
 * провайдера: по ним приложение находит платёж и заводит недостающую запись.
 */
final class RefundStateData extends Data
{
    /**
     * @param  string|null  $providerPaymentId  платёж, по которому сделан возврат
     * @param  int|null  $amount  сумма, вернувшаяся пользователю, в копейках
     * @param  string|null  $cancellationReason  причина отказа, названная провайдером
     */
    public function __construct(
        public bool $isProviderAvailable,
        public ?RefundStatus $status = null,
        public ?string $providerPaymentId = null,
        public ?int $amount = null,
        public ?string $cancellationReason = null,
    ) {}

    /**
     * Провайдер держит возврат открытым: деньги ещё не ушли пользователю.
     */
    public static function pending(?string $providerPaymentId = null, ?int $amount = null): self
    {
        return new self(
            isProviderAvailable: true,
            status: RefundStatus::Pending,
            providerPaymentId: $providerPaymentId,
            amount: $amount,
        );
    }

    /**
     * Возврат исполнен: деньги ушли на платёжное средство пользователя.
     */
    public static function succeeded(string $providerPaymentId, int $amount): self
    {
        return new self(
            isProviderAvailable: true,
            status: RefundStatus::Succeeded,
            providerPaymentId: $providerPaymentId,
            amount: $amount,
        );
    }

    /**
     * Возврат не состоялся. Причину провайдер называет не всегда.
     */
    public static function canceled(
        ?string $providerPaymentId = null,
        ?int $amount = null,
        ?string $cancellationReason = null,
    ): self {
        return new self(
            isProviderAvailable: true,
            status: RefundStatus::Canceled,
            providerPaymentId: $providerPaymentId,
            amount: $amount,
            cancellationReason: $cancellationReason,
        );
    }

    /**
     * Состояние узнать не удалось: возврат остаётся в ожидании и попадает
     * в следующий прогон досверки.
     */
    public static function providerUnavailable(): self
    {
        return new self(isProviderAvailable: false);
    }
}

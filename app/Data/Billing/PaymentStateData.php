<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\PaymentStatus;
use Spatie\LaravelData\Data;

/**
 * Состояние платежа, полученное запросом к платёжному провайдеру. Недоступность
 * провайдера — такое же состояние ответа, а не исключение: её одинаково
 * обрабатывают кабинет, обработчик уведомления и фоновая досверка.
 */
final class PaymentStateData extends Data
{
    /**
     * @param  int|null  $paidAmount  фактически оплаченная сумма в копейках
     * @param  int|null  $incomeAmount  сумма, которую получит магазин: платёж за вычетом комиссии провайдера
     * @param  string|null  $cancellationReason  причина отказа, названная провайдером
     */
    public function __construct(
        public bool $isProviderAvailable,
        public ?PaymentStatus $status = null,
        public ?int $paidAmount = null,
        public ?int $incomeAmount = null,
        public ?string $cancellationReason = null,
    ) {}

    /**
     * Провайдер держит платёж открытым: оплата ещё не подтверждена.
     */
    public static function pending(): self
    {
        return new self(isProviderAvailable: true, status: PaymentStatus::Pending);
    }

    /**
     * Оплата подтверждена. На баланс идёт фактически оплаченная сумма,
     * а не запрошенная: заплаченное пользователем важнее нашей записи.
     * Полученное магазином даёт фактическую комиссию провайдера, и назвать
     * его провайдер может не всегда.
     */
    public static function paid(int $paidAmount, ?int $incomeAmount = null): self
    {
        return new self(
            isProviderAvailable: true,
            status: PaymentStatus::Paid,
            paidAmount: $paidAmount,
            incomeAmount: $incomeAmount,
        );
    }

    /**
     * Оплата не состоялась. Причину провайдер называет не всегда.
     */
    public static function canceled(?string $cancellationReason = null): self
    {
        return new self(
            isProviderAvailable: true,
            status: PaymentStatus::Canceled,
            cancellationReason: $cancellationReason,
        );
    }

    /**
     * Состояние узнать не удалось: платёж остаётся в ожидании и попадает
     * в следующий прогон досверки.
     */
    public static function providerUnavailable(): self
    {
        return new self(isProviderAvailable: false);
    }
}

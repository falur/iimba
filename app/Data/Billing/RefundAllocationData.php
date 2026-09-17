<?php

declare(strict_types=1);

namespace App\Data\Billing;

use Spatie\LaravelData\Data;

/**
 * Доля возврата, пришедшаяся на один платёж. Каждая доля становится отдельным
 * возвратом со своим кассовым чеком и своим ключом идемпотентности: провайдер
 * возвращает деньги только по платежу и только на исходное платёжное средство.
 */
final class RefundAllocationData extends Data
{
    /**
     * @param  int  $paymentId  платёж, с которого возвращается доля
     * @param  int  $amount  списание с баланса: выплата плюс удержанная комиссия
     * @param  int  $payoutAmount  сумма, уходящая на платёжное средство пользователя
     * @param  int  $feeAmount  комиссия провайдера за приём платежа в части этой доли
     */
    public function __construct(
        public int $paymentId,
        public int $amount,
        public int $payoutAmount,
        public int $feeAmount,
    ) {}
}

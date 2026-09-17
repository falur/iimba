<?php

declare(strict_types=1);

namespace App\Data\Billing;

use Spatie\LaravelData\Data;

/**
 * Платёж, по которому ещё можно вернуть деньги. Доступное по платежу меньше
 * его суммы на всё, что по нему уже вернулось или вот-вот вернётся: больше,
 * чем платёж принёс, провайдер вернуть не позволит, и возврат в ожидании свою
 * часть платежа для него уже занял. Фактическая комиссия известна — платёж
 * без неё до раскладки не доходит.
 */
final class RefundablePaymentData extends Data
{
    /**
     * @param  int  $paymentId  платёж возврата
     * @param  int  $amount  сумма платежа в копейках
     * @param  int  $providerFee  фактическая комиссия провайдера за приём платежа
     * @param  int  $availableAmount  сколько ещё можно вернуть по этому платежу
     */
    public function __construct(
        public int $paymentId,
        public int $amount,
        public int $providerFee,
        public int $availableAmount,
    ) {}
}

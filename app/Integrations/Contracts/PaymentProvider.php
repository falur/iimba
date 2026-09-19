<?php

declare(strict_types=1);

namespace App\Integrations\Contracts;

use App\Data\Billing\PaymentCreationData;
use App\Data\Billing\PaymentCreationResultData;
use App\Data\Billing\PaymentStateData;
use App\Data\Billing\RefundCreationData;
use App\Data\Billing\RefundCreationResultData;
use App\Data\Billing\RefundStateData;

/**
 * Единственный выход к платёжному провайдеру. За контрактом скрыты формат
 * запроса, разбор ответа, обработка ошибок провайдера и приведение его
 * состояний к перечислению приложения. Ошибки транспорта наружу исключением
 * не выходят: недоступность возвращается состоянием ответа, чтобы кабинет,
 * обработчик уведомления и фоновая досверка обрабатывали её одинаково.
 */
interface PaymentProvider
{
    /**
     * Завести платёж на сумму запроса и получить страницу оплаты. Ключ
     * идемпотентности запроса — ключ самого платежа: повторный запрос
     * с тем же ключом второго платежа у провайдера не создаёт.
     */
    public function createPayment(PaymentCreationData $request): PaymentCreationResultData;

    /**
     * Состояние платежа по его идентификатору у провайдера. Единственный
     * источник истины о платеже: ни адресу возврата с оплаты, ни телу
     * уведомления приложение не доверяет. Кроме состояния оплаты несёт
     * оплаченную сумму и полученное магазином.
     */
    public function paymentState(string $providerPaymentId): PaymentStateData;

    /**
     * Завести возврат по платежу. Ключ идемпотентности запроса — ключ самого
     * возврата: повторный запрос с тем же ключом второго возврата у провайдера
     * не создаёт. Отказ в возврате приходит разобранным ответом — состоянием
     * «отменён» с причиной, — а любой другой исход запроса означает только, что
     * исход неизвестен: возврат при нём мог быть создан.
     */
    public function createRefund(RefundCreationData $request): RefundCreationResultData;

    /**
     * Состояние возврата по его идентификатору у провайдера. Единственный
     * источник истины о возврате: телу уведомления приложение не доверяет
     * и здесь.
     */
    public function refundState(string $providerRefundId): RefundStateData;
}

<?php

declare(strict_types=1);

namespace App\Data\Billing;

use Spatie\LaravelData\Data;

/**
 * Запрос на создание возврата у провайдера. Возврат привязан к платежу: вернуть
 * деньги вне платежа провайдер не умеет, и уходят они на то платёжное средство,
 * с которого пришла оплата. Наружу идут только сумма выплаты и адрес почты,
 * на который провайдер отправляет кассовый чек возврата.
 */
final class RefundCreationData extends Data
{
    /**
     * @param  string  $providerPaymentId  платёж, по которому идёт возврат
     * @param  int  $amount  сумма выплаты пользователю в копейках, без удержанной комиссии
     * @param  string  $description  описание возврата
     * @param  string  $receiptItemDescription  название единственной позиции чека возврата
     * @param  string  $receiptEmail  адрес почты, на который уходит кассовый чек возврата
     * @param  string  $idempotencyKey  ключ возврата: уходит заголовком идемпотентности
     */
    public function __construct(
        public string $providerPaymentId,
        public int $amount,
        public string $description,
        public string $receiptItemDescription,
        public string $receiptEmail,
        public string $idempotencyKey,
    ) {}
}

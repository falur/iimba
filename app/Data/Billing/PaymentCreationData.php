<?php

declare(strict_types=1);

namespace App\Data\Billing;

use Spatie\LaravelData\Data;

/**
 * Запрос на создание платежа у провайдера. Наружу уходят только сумма
 * и адрес почты, на который провайдер отправляет кассовый чек: чек без адреса
 * получателя невозможен. Ни имени, ни идентификатора пользователя,
 * ни сведений о балансе в запросе нет.
 */
final class PaymentCreationData extends Data
{
    /**
     * @param  int  $amount  сумма платежа в копейках
     * @param  string  $description  описание платежа; оно же — название позиции чека
     * @param  string  $returnUrl  адрес, на который провайдер вернёт пользователя с оплаты
     * @param  string  $receiptEmail  адрес почты, на который уходит кассовый чек
     * @param  string  $idempotencyKey  ключ платежа: уходит заголовком идемпотентности
     */
    public function __construct(
        public int $amount,
        public string $description,
        public string $returnUrl,
        public string $receiptEmail,
        public string $idempotencyKey,
    ) {}
}

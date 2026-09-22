<?php

declare(strict_types=1);

namespace App\Integrations\Contracts;

use App\Data\Auth\SocialIdentityResultData;
use App\Enums\SocialProvider;

/**
 * Единственный выход к провайдерам входа — VK ID и Яндекс OAuth. За контрактом
 * скрыты протокол согласия, разбор возврата и обработка ошибок провайдера.
 * Ошибки транспорта наружу исключением не выходят: отказ человека, недоступность
 * провайдера и неразобранный ответ приходят состоянием результата, потому что
 * все они одинаково возвращают человека на страницу входа с объяснением.
 */
interface SocialIdentityProvider
{
    /**
     * Адрес страницы согласия провайдера, на которую уходит браузер. Вместе
     * с адресом запоминается состояние запроса: возврат без него принят
     * не будет.
     */
    public function consentUrl(SocialProvider $provider): string;

    /**
     * Личность человека по возврату провайдера: идентификатор профиля,
     * адрес почты и имя — либо причина, по которой личности нет.
     */
    public function identity(SocialProvider $provider): SocialIdentityResultData;
}

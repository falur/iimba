<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Откуда пришёл возврат. Возврат административной части приложение заводит
 * само и удерживает из выплаты комиссию провайдера; возврат кабинета ЮKassa
 * приложение только отражает — сумму выплаты назначили не мы, поэтому
 * с баланса списывается ровно она.
 */
enum RefundOrigin: string
{
    /** Возврат запущен администратором из карточки пользователя. */
    case Administration = 'administration';

    /** Возврат сделан на стороне провайдера и лишь отражён приложением. */
    case ProviderDashboard = 'provider_dashboard';

    /**
     * Название происхождения для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::Administration => 'Административная часть',
            self::ProviderDashboard => 'Кабинет ЮKassa',
        };
    }
}

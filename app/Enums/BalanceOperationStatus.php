<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Состояние записи журнала. Значимо только для удержания: остальные операции
 * совершаются целиком и сразу и заводятся закрытыми.
 */
enum BalanceOperationStatus: string
{
    /** Удержание действует: эти средства недоступны для других операций. */
    case Active = 'active';

    /** Операция завершена: удержание закрыто возвратом. */
    case Closed = 'closed';

    /**
     * Название состояния для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'Действует',
            self::Closed => 'Закрыта',
        };
    }
}

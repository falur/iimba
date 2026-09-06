<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Вид записи журнала денежных операций. Журнал — источник истины: баланс
 * пользователя производен от него и в обход журнала не меняется.
 */
enum BalanceOperationType: string
{
    /** Пополнение баланса. */
    case TopUp = 'top_up';

    /** Удержание под начатую операцию: баланс не двигает, доступный остаток уменьшает. */
    case Hold = 'hold';

    /** Возврат удержания: баланс не двигает, доступный остаток возвращает. */
    case HoldRelease = 'hold_release';

    /** Списание фактической стоимости. */
    case Charge = 'charge';

    /** Корректировка администратором с обязательной причиной. */
    case Adjustment = 'adjustment';

    /**
     * Название вида для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::TopUp => 'Пополнение',
            self::Hold => 'Удержание',
            self::HoldRelease => 'Возврат удержания',
            self::Charge => 'Списание',
            self::Adjustment => 'Корректировка',
        };
    }

    /**
     * Двигает ли операция баланс. Удержание и его возврат баланс не трогают:
     * они меняют только доступный остаток.
     */
    public function movesBalance(): bool
    {
        return match ($this) {
            self::TopUp, self::Charge, self::Adjustment => true,
            self::Hold, self::HoldRelease => false,
        };
    }

    /**
     * Показывается ли операция пользователю в истории. Удержания и их возвраты —
     * внутренний механизм и в историю не попадают.
     */
    public function isVisibleToUser(): bool
    {
        return match ($this) {
            self::TopUp, self::Charge, self::Adjustment => true,
            self::Hold, self::HoldRelease => false,
        };
    }
}

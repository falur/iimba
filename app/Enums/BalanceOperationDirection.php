<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Куда операция двигает средства. У пополнения и возврата удержания это плюс,
 * у удержания и списания — минус, у корректировки направление выбирает
 * администратор. Двигает ли операция сам баланс или только доступный остаток,
 * определяет её вид.
 */
enum BalanceOperationDirection: string
{
    /** Средств становится больше. */
    case Plus = 'plus';

    /** Средств становится меньше. */
    case Minus = 'minus';

    /**
     * Название направления для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::Plus => 'Плюс',
            self::Minus => 'Минус',
        };
    }

    /**
     * Знак, с которым сумма операции применяется к балансу.
     */
    public function sign(): int
    {
        return match ($this) {
            self::Plus => 1,
            self::Minus => -1,
        };
    }
}

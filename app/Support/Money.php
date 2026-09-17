<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Показ денежных величин. Суммы хранятся целыми числами в копейках,
 * поэтому и разбираются на рубли и копейки целочисленно: `float`
 * к денежным величинам не применяется даже при форматировании.
 */
final class Money
{
    /** Копеек в рубле. */
    private const int KOPECKS_IN_RUBLE = 100;

    /** Тысячных долей копейки в копейке. */
    private const int THOUSANDTHS_IN_KOPECK = 1000;

    /**
     * Сумма в копейках в виде «1 234,56 ₽».
     */
    public static function format(int $kopecks): string
    {
        $sign = $kopecks < 0 ? '−' : '';
        $absolute = abs($kopecks);

        return sprintf(
            '%s%s,%02d ₽',
            $sign,
            number_format(num: intdiv(num1: $absolute, num2: self::KOPECKS_IN_RUBLE), decimals: 0, decimal_separator: ',', thousands_separator: ' '),
            $absolute % self::KOPECKS_IN_RUBLE,
        );
    }

    /**
     * Сумма в рублях, введённая человеком, в копейки. Разбирается посимвольно,
     * а не через `float`: дробная арифметика к деньгам не применяется.
     * Нечисловая запись возвращает `null`.
     */
    public static function parseRubles(string $value): ?int
    {
        $normalized = str_replace(search: [' ', ' ', ','], replace: ['', '', '.'], subject: trim($value));

        if ($normalized === '' || ! preg_match(pattern: '/^-?\d+(\.\d{1,2})?$/', subject: $normalized)) {
            return null;
        }

        $isNegative = str_starts_with(haystack: $normalized, needle: '-');
        [$rubles, $kopecks] = array_pad(array: explode(separator: '.', string: ltrim(string: $normalized, characters: '-'), limit: 2), length: 2, value: '0');

        $total = (int) $rubles * self::KOPECKS_IN_RUBLE + (int) str_pad(string: $kopecks, length: 2, pad_string: '0');

        return $isNegative ? -$total : $total;
    }

    /**
     * Сумма в копейках в виде «1000.00» — рублёвая строка для внешнего
     * контракта. Разбирается целочисленно: дробная арифметика к деньгам
     * не применяется и здесь.
     */
    public static function toRublesString(int $kopecks): string
    {
        return sprintf(
            '%d.%02d',
            intdiv(num1: $kopecks, num2: self::KOPECKS_IN_RUBLE),
            abs($kopecks) % self::KOPECKS_IN_RUBLE,
        );
    }

    /**
     * Тысячные доли копейки в копейки с округлением вверх:
     * расхождение всегда в нашу пользу.
     */
    public static function fromThousandths(int $thousandths): int
    {
        return intdiv(num1: $thousandths + self::THOUSANDTHS_IN_KOPECK - 1, num2: self::THOUSANDTHS_IN_KOPECK);
    }
}

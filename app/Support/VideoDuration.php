<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Длительность ролика в значениях параметра генерации. Провайдер объявляет её
 * по-разному — `8s`, `8`, числом 8 или парой «наименьшее — наибольшее», — а цена
 * считается в целых секундах, поэтому значения приводятся к ним здесь.
 *
 * Само значение параметра при этом не переписывается: наружу уходит ровно то,
 * что объявил провайдер.
 */
final class VideoDuration
{
    /** Наибольшее число значений, предлагаемых из диапазона. */
    private const int MAX_RANGE_VALUES = 60;

    /**
     * Число секунд в значении параметра или `null`, если его там нет: значение
     * вроде `auto` длительности не задаёт, и цену по нему объявить нельзя.
     */
    public static function secondsOf(string $value): ?int
    {
        if (preg_match(pattern: '/^\s*(\d+)/', subject: $value, matches: $matches) !== 1) {
            return null;
        }

        $seconds = (int) $matches[1];

        return $seconds > 0 ? $seconds : null;
    }

    /**
     * Целые секунды диапазона как значения параметра. Провайдер объявляет
     * длительность парой границ чаще, чем перечислением, и без такого списка
     * пользователю нечего было бы выбрать.
     *
     * @return array<int, string>
     */
    public static function valuesForRange(int $minimum, int $maximum): array
    {
        $from = max(1, $minimum);
        $to = min($maximum, $from + self::MAX_RANGE_VALUES - 1);

        if ($to < $from) {
            return [];
        }

        $values = [];

        for ($seconds = $from; $seconds <= $to; $seconds++) {
            $values[] = (string) $seconds;
        }

        return $values;
    }
}

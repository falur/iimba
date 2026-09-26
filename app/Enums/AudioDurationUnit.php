<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * В каких единицах модель принимает длительность. Внутри приложения
 * длительность везде хранится и считается целыми секундами, а провайдеру
 * уходит в той единице, которую объявила схема входа: одна модель ждёт
 * секунды, другая — миллисекунды, и посланное не в той единице даёт трек
 * другой длины и счёт не по объявленной цене.
 */
enum AudioDurationUnit: string
{
    /** Поле длительности в секундах. */
    case Seconds = 'seconds';

    /** Поле длительности в миллисекундах. */
    case Milliseconds = 'milliseconds';

    /**
     * Значение поля провайдера для заказанных секунд.
     */
    public function fromSeconds(int $seconds): int
    {
        return match ($this) {
            self::Seconds => $seconds,
            self::Milliseconds => $seconds * 1000,
        };
    }

    /**
     * Наименьшая целая секунда, которую поле ещё принимает. Границу схема
     * объявляет дробной — полсекунды у эффектов, — и округление вниз вывело бы
     * пользователя за принимаемый моделью диапазон.
     */
    public function lowerBoundSeconds(float $value): int
    {
        return (int) ceil($this->toSeconds($value));
    }

    /**
     * Наибольшая целая секунда, которую поле ещё принимает.
     */
    public function upperBoundSeconds(float $value): int
    {
        return (int) floor($this->toSeconds($value));
    }

    /**
     * Значение поля провайдера в секундах.
     */
    private function toSeconds(float $value): float
    {
        return match ($this) {
            self::Seconds => $value,
            self::Milliseconds => $value / 1000,
        };
    }
}

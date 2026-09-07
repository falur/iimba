<?php

declare(strict_types=1);

namespace App\Data\Image;

use Spatie\LaravelData\Data;

/**
 * Количество единиц тарификации обыкновенной дробью. Провайдер тарифицирует
 * и дробное число единиц — площадь редко укладывается в целые мегапиксели, —
 * а денежный расчёт обязан оставаться целочисленным, поэтому числитель
 * и знаменатель до самой стоимости не сокращаются в промежуточное значение.
 */
final class ImageBillingUnitsData extends Data
{
    public function __construct(
        public int $numerator,
        public int $denominator,
    ) {}

    /**
     * Целое число единиц.
     */
    public static function whole(int $units): self
    {
        return new self(numerator: $units, denominator: 1);
    }

    /**
     * Та же величина, умноженная на долю. Общие делители сокращаются
     * до умножения, а не после: произведение непокращённой площади с ценой
     * за единицу переполнило бы целое.
     */
    public function multipliedBy(int $numerator, int $denominator): self
    {
        $crossLeft = self::greatestCommonDivisor(first: $numerator, second: $this->denominator);
        $crossRight = self::greatestCommonDivisor(first: $this->numerator, second: $denominator);

        return new self(
            numerator: intdiv(num1: $this->numerator, num2: max(1, $crossRight)) * intdiv(num1: $numerator, num2: max(1, $crossLeft)),
            denominator: intdiv(num1: $this->denominator, num2: max(1, $crossLeft)) * intdiv(num1: $denominator, num2: max(1, $crossRight)),
        );
    }

    /**
     * Та же величина с прибавленной дробью.
     */
    public function plus(int $numerator, int $denominator): self
    {
        return (new self(
            numerator: $this->numerator * $denominator + $numerator * $this->denominator,
            denominator: $this->denominator * $denominator,
        ))->reduced();
    }

    /**
     * Дробь, сокращённая на общий делитель: без сокращения произведение
     * с ценой за единицу переполнило бы целое на крупных площадях.
     */
    public function reduced(): self
    {
        $divisor = self::greatestCommonDivisor(first: $this->numerator, second: $this->denominator);

        if ($divisor <= 1) {
            return $this;
        }

        return new self(
            numerator: intdiv(num1: $this->numerator, num2: $divisor),
            denominator: intdiv(num1: $this->denominator, num2: $divisor),
        );
    }

    /**
     * Наибольший общий делитель. Отрицательных величин здесь не бывает:
     * и площади, и доли неотрицательны.
     */
    private static function greatestCommonDivisor(int $first, int $second): int
    {
        while ($second !== 0) {
            [$first, $second] = [$second, $first % $second];
        }

        return $first;
    }
}

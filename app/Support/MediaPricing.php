<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Billing\BillingUnitsData;

/**
 * Денежный аппарат генерации медиа, общий для изображений и видео.
 * Себестоимость складывается из двух половин: цену за единицу тарификации даёт
 * провайдер, а количество единиц считает формула модели своего домена.
 *
 * ```
 * стоимость = ⌈ цена_за_единицу × числитель_единиц / знаменатель_единиц ⌉
 * ```
 *
 * Цены хранятся в тысячных долях копейки, суммы — в копейках. Все расчёты
 * целочисленные: дробное число единиц живёт обыкновенной дробью и округляется
 * только на последнем шаге, вверх — расхождение всегда в нашу пользу.
 */
final class MediaPricing
{
    /** Тысячных долей копейки в копейке. */
    private const int THOUSANDTHS_IN_KOPECK = 1000;

    /**
     * Себестоимость генерации в тысячных долях копейки.
     *
     * @param  int  $unitPrice  цена провайдера за единицу в тысячных долях копейки
     */
    public static function costThousandths(BillingUnitsData $units, int $unitPrice): int
    {
        $cost = $units->multipliedBy(numerator: $unitPrice, denominator: 1);

        return self::divideRoundingUp(dividend: $cost->numerator, divisor: $cost->denominator);
    }

    /**
     * Себестоимость провайдера в копейках.
     */
    public static function providerCost(int $costThousandths): int
    {
        return self::divideRoundingUp(dividend: $costThousandths, divisor: self::THOUSANDTHS_IN_KOPECK);
    }

    /**
     * Цена для пользователя в копейках: себестоимость с наценкой.
     */
    public static function amount(int $costThousandths, int $markupPercent): int
    {
        return self::divideRoundingUp(
            dividend: $costThousandths * (100 + $markupPercent),
            divisor: 100 * self::THOUSANDTHS_IN_KOPECK,
        );
    }

    /**
     * Расхождение нашего списания с фактическим счётом провайдера в копейках.
     * Положительное — списали меньше факта и недостачу нужно дописать,
     * отрицательное — списали больше и переплату нужно вернуть.
     *
     * Цена от факта считается тем же расчётом, что и первичное списание,
     * и по наценке, сохранённой в самой генерации: иначе смена наценки
     * после генерации выглядела бы расхождением с провайдером.
     */
    public static function reconciliationDifference(int $providerActualCost, int $markupPercent, int $chargedAmount): int
    {
        $amountFromActualCost = self::amount(
            costThousandths: $providerActualCost * self::THOUSANDTHS_IN_KOPECK,
            markupPercent: $markupPercent,
        );

        return $amountFromActualCost - $chargedAmount;
    }

    /**
     * Целочисленное деление с округлением вверх. Отрицательных величин здесь
     * не бывает: и цены, и количества единиц неотрицательны.
     */
    public static function divideRoundingUp(int $dividend, int $divisor): int
    {
        return intdiv(num1: $dividend + $divisor - 1, num2: $divisor);
    }
}

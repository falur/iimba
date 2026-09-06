<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImagePriceMultiplierData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImageSizeData;
use App\Enums\ImageBillingUnit;

/**
 * Ценообразование генерации изображений. Себестоимость считается по правилу
 * расчёта модели: цена за изображение либо за мегапиксель с округлением вверх,
 * ступени по площади результата, множители по значению параметра, отдельная
 * цена первой единицы и учёт мегапикселей исходного изображения.
 *
 * Цены правила хранятся в тысячных долях копейки, суммы — в копейках.
 * Все расчёты целочисленные с округлением вверх: расхождение всегда
 * в нашу пользу.
 */
final class ImagePricing
{
    /** Пикселей в мегапикселе — единице тарификации по площади. */
    private const int PIXELS_IN_MEGAPIXEL = 1_000_000;

    /** Тысячных долей копейки в копейке. */
    private const int THOUSANDTHS_IN_KOPECK = 1000;

    /** Доля, в которой задан множитель цены. */
    private const int FACTOR_SCALE = 1000;

    /**
     * Себестоимость генерации в тысячных долях копейки.
     *
     * @param  array<int, ImageSizeData>  $images  размеры изображений результата
     * @param  array<int, ImageGenerationParameterData>  $parameters  выбранные значения параметров
     * @param  int  $inputPixels  площадь исходного изображения, если модель его тарифицирует
     */
    public static function costThousandths(
        ImagePriceRuleData $rule,
        array $images,
        array $parameters,
        int $inputPixels = 0,
    ): int {
        $cost = 0;
        $values = self::valuesOf($parameters);

        foreach ($images as $image) {
            $cost += self::imageCost(rule: $rule, image: $image, values: $values);
        }

        if ($rule->countsInput && $inputPixels > 0) {
            $cost += self::megapixelsOf($inputPixels) * $rule->price;
        }

        if ($rule->inputPrice !== null && $inputPixels > 0) {
            $cost += $rule->inputPrice;
        }

        return self::divideRoundingUp(
            dividend: $cost * self::factor(rule: $rule, parameters: $parameters),
            divisor: self::FACTOR_SCALE,
        );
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
     * Цена одного изображения в тысячных долях копейки до множителей. Цена
     * по ценовой таблице старше остальных способов: там, где провайдер задал
     * её сочетанием параметров, вывести её из площади нельзя.
     *
     * @param  array<string, string>  $values  выбранные значения параметров
     */
    private static function imageCost(ImagePriceRuleData $rule, ImageSizeData $image, array $values): int
    {
        $tabulated = $rule->priceForValues($values);

        if ($tabulated !== null) {
            return $tabulated;
        }

        if ($rule->unit === ImageBillingUnit::Image) {
            return $rule->priceForArea($image->pixels());
        }

        $megapixels = self::megapixelsOf($image->pixels());

        return $rule->firstUnitPrice() + ($megapixels - 1) * $rule->price;
    }

    /**
     * Мегапиксели изображения по счёту провайдера: он округляет площадь
     * до ближайшего мегапикселя, но меньше одного не считает. Так, 1024×1024
     * и 512×512 стоят как один мегапиксель, а 1920×1080 — как два.
     */
    private static function megapixelsOf(int $pixels): int
    {
        return max(1, intdiv(
            num1: $pixels + intdiv(num1: self::PIXELS_IN_MEGAPIXEL, num2: 2),
            num2: self::PIXELS_IN_MEGAPIXEL,
        ));
    }

    /**
     * Выбранные значения параметров, разложенные по имени параметра.
     *
     * @param  array<int, ImageGenerationParameterData>  $parameters
     * @return array<string, string>
     */
    private static function valuesOf(array $parameters): array
    {
        $values = [];

        foreach ($parameters as $parameter) {
            $values[$parameter->name->value] = $parameter->value;
        }

        return $values;
    }

    /**
     * Произведение множителей правила по выбранным значениям параметров,
     * в тысячных долях.
     *
     * @param  array<int, ImageGenerationParameterData>  $parameters
     */
    private static function factor(ImagePriceRuleData $rule, array $parameters): int
    {
        $factor = self::FACTOR_SCALE;

        foreach ($rule->multipliers as $multiplier) {
            $factor = intdiv(
                num1: $factor * $multiplier->factorFor(self::valueOf(parameters: $parameters, multiplier: $multiplier)),
                num2: self::FACTOR_SCALE,
            );
        }

        return $factor;
    }

    /**
     * Выбранное значение параметра, к которому привязан множитель.
     *
     * @param  array<int, ImageGenerationParameterData>  $parameters
     */
    private static function valueOf(array $parameters, ImagePriceMultiplierData $multiplier): ?string
    {
        foreach ($parameters as $parameter) {
            if ($parameter->name === $multiplier->parameter) {
                return $parameter->value;
            }
        }

        return null;
    }

    /**
     * Целочисленное деление с округлением вверх. Отрицательных величин здесь
     * не бывает: и цены, и площади неотрицательны.
     */
    private static function divideRoundingUp(int $dividend, int $divisor): int
    {
        return intdiv(num1: $dividend + $divisor - 1, num2: $divisor);
    }
}

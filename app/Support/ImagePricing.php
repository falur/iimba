<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Billing\BillingUnitsData;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImagePriceMultiplierData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImageSizeData;
use App\Enums\ImagePriceFormula;

/**
 * Количество единиц тарификации генерации изображений: формулы площади и их
 * уточнения. Деньгами отсюда не считают — цену за единицу, наценку
 * и расхождение со счётом знает общий денежный аппарат `MediaPricing`,
 * а здесь живёт только то, что зависит от площади изображений.
 *
 * Число единиц остаётся обыкновенной дробью: площадь редко укладывается
 * в целые мегапиксели, а денежный расчёт обязан быть целочисленным.
 */
final class ImagePricing
{
    /** Пикселей в мегапикселе: провайдер считает площадь в 2²⁰ пикселей. */
    private const int PIXELS_IN_MEGAPIXEL = 1_048_576;

    /** Доля, в которой задан множитель по значению параметра. */
    private const int FACTOR_SCALE = 1000;

    /** Токенов в миллионе: в них провайдер объявляет надбавку за промпт. */
    private const int TOKENS_IN_MILLION = 1_000_000;

    /** Символов промпта на один токен. */
    private const int CHARACTERS_IN_TOKEN = 3;

    /**
     * Число токенов промпта: провайдер считает их по тексту, а приложению
     * до запуска известна только его длина.
     */
    public static function promptTokens(string $prompt): int
    {
        return MediaPricing::divideRoundingUp(dividend: mb_strlen($prompt), divisor: self::CHARACTERS_IN_TOKEN);
    }

    /**
     * Количество единиц тарификации: формула модели, затем множитель
     * по значению параметра, затем надбавка за токены промпта. `null` — число
     * единиц по выбранным параметрам неизвестно: цену такой генерации
     * приложение объявить не может.
     *
     * @param  array<int, ImageSizeData>  $images  размеры изображений результата
     * @param  array<int, ImageGenerationParameterData>  $parameters  выбранные значения параметров
     * @param  int  $inputPixels  площадь исходного изображения, если модель его тарифицирует
     * @param  string  $prompt  промпт: у части моделей его токены входят в счёт
     */
    public static function units(
        ImagePriceRuleData $rule,
        array $images,
        array $parameters,
        int $inputPixels = 0,
        string $prompt = '',
    ): ?BillingUnitsData {
        $base = self::baseUnits(rule: $rule, images: $images, parameters: $parameters, inputPixels: $inputPixels);

        if (! $base instanceof BillingUnitsData) {
            return null;
        }

        $units = $base->multipliedBy(
            numerator: self::factor(rule: $rule, parameters: $parameters),
            denominator: self::FACTOR_SCALE,
        );

        return self::withPromptTokens(rule: $rule, units: $units, prompt: $prompt);
    }

    /**
     * Количество единиц по виду формулы, до множителей и надбавок.
     *
     * @param  array<int, ImageSizeData>  $images
     * @param  array<int, ImageGenerationParameterData>  $parameters
     */
    private static function baseUnits(
        ImagePriceRuleData $rule,
        array $images,
        array $parameters,
        int $inputPixels,
    ): ?BillingUnitsData {
        return match ($rule->formula) {
            ImagePriceFormula::PerImage => BillingUnitsData::whole(count($images)),
            ImagePriceFormula::PerArea => self::areaUnits(rule: $rule, images: $images, inputPixels: $inputPixels),
            ImagePriceFormula::PerAreaSteps => self::steppedUnits(rule: $rule, images: $images),
            ImagePriceFormula::FirstPlusExtra => self::firstPlusExtraUnits(rule: $rule, images: $images, inputPixels: $inputPixels),
            ImagePriceFormula::Matrix => self::matrixUnits(rule: $rule, images: $images, parameters: $parameters),
        };
    }

    /**
     * Единицы по площади результата. Провайдер округляет площадь вверх
     * до целой единицы не у всех моделей: там, где он этого не объявил,
     * площадь считается дробно.
     *
     * @param  array<int, ImageSizeData>  $images
     */
    private static function areaUnits(ImagePriceRuleData $rule, array $images, int $inputPixels): BillingUnitsData
    {
        $countedInputPixels = $rule->countsInput ? $inputPixels : 0;

        if (! $rule->roundsAreaUp) {
            return new BillingUnitsData(
                numerator: self::totalPixels($images) + $countedInputPixels,
                denominator: self::PIXELS_IN_MEGAPIXEL,
            );
        }

        $units = 0;

        foreach ($images as $image) {
            $units += self::megapixelsRoundedUp($image->pixels());
        }

        return BillingUnitsData::whole($units + self::megapixelsRoundedUp($countedInputPixels));
    }

    /**
     * Единицы по ступеням площади: каждое изображение попадает в свою ступень.
     *
     * @param  array<int, ImageSizeData>  $images
     */
    private static function steppedUnits(ImagePriceRuleData $rule, array $images): BillingUnitsData
    {
        $units = 0;

        foreach ($images as $image) {
            $units += $rule->unitsForArea($image->pixels());
        }

        return new BillingUnitsData(numerator: $units, denominator: ImagePriceRuleData::UNIT_SCALE);
    }

    /**
     * Единицы модели, у которой первая единица целая, а каждая следующая
     * считается своей долей. Площади исходного изображения и результата
     * складываются до округления и округляются вверх один раз: провайдер
     * тарифицирует их одной величиной, а не порознь.
     *
     * @param  array<int, ImageSizeData>  $images
     */
    private static function firstPlusExtraUnits(ImagePriceRuleData $rule, array $images, int $inputPixels): BillingUnitsData
    {
        $pixels = self::totalPixels($images) + ($rule->countsInput ? $inputPixels : 0);
        $megapixels = max(1, self::megapixelsRoundedUp($pixels));

        return new BillingUnitsData(
            numerator: $rule->extraUnitDenominator + $rule->extraUnitNumerator * ($megapixels - 1),
            denominator: $rule->extraUnitDenominator,
        );
    }

    /**
     * Единицы по таблице сочетаний значений параметров. Сочетания, которого
     * в таблице нет, приложение объявить не может.
     *
     * @param  array<int, ImageSizeData>  $images
     * @param  array<int, ImageGenerationParameterData>  $parameters
     */
    private static function matrixUnits(ImagePriceRuleData $rule, array $images, array $parameters): ?BillingUnitsData
    {
        $units = $rule->unitsForValues(self::valuesOf($parameters));

        if ($units === null) {
            return null;
        }

        return new BillingUnitsData(
            numerator: count($images) * $units,
            denominator: ImagePriceRuleData::UNIT_SCALE,
        );
    }

    /**
     * Надбавка за токены промпта. Она есть только у моделей, которые провайдер
     * тарифицирует с учётом текста запроса.
     */
    private static function withPromptTokens(ImagePriceRuleData $rule, BillingUnitsData $units, string $prompt): BillingUnitsData
    {
        if ($rule->promptTokenUnitsPerMillion <= 0) {
            return $units;
        }

        $tokens = self::promptTokens($prompt);

        if ($tokens <= 0) {
            return $units;
        }

        return $units->plus(
            numerator: $rule->promptTokenUnitsPerMillion * $tokens,
            denominator: self::TOKENS_IN_MILLION,
        );
    }

    /**
     * Суммарная площадь изображений результата.
     *
     * @param  array<int, ImageSizeData>  $images
     */
    private static function totalPixels(array $images): int
    {
        $pixels = 0;

        foreach ($images as $image) {
            $pixels += $image->pixels();
        }

        return $pixels;
    }

    /**
     * Площадь в целых мегапикселях с округлением вверх.
     */
    private static function megapixelsRoundedUp(int $pixels): int
    {
        return MediaPricing::divideRoundingUp(dividend: $pixels, divisor: self::PIXELS_IN_MEGAPIXEL);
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
}

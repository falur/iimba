<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Image\ImageBillingUnitsData;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImagePriceMultiplierData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImageSizeData;
use App\Enums\ImagePriceFormula;

/**
 * Ценообразование генерации изображений. Себестоимость складывается из двух
 * половин: цену за единицу тарификации даёт провайдер, а количество единиц
 * считает формула модели.
 *
 * ```
 * стоимость = ⌈ цена_за_единицу × числитель_единиц / знаменатель_единиц ⌉
 * ```
 *
 * Цены хранятся в тысячных долях копейки, суммы — в копейках. Все расчёты
 * целочисленные: дробное число единиц живёт обыкновенной дробью и округляется
 * только на последнем шаге, вверх — расхождение всегда в нашу пользу.
 */
final class ImagePricing
{
    /** Пикселей в мегапикселе: провайдер считает площадь в 2²⁰ пикселей. */
    private const int PIXELS_IN_MEGAPIXEL = 1_048_576;

    /** Тысячных долей копейки в копейке. */
    private const int THOUSANDTHS_IN_KOPECK = 1000;

    /** Доля, в которой задан множитель по значению параметра. */
    private const int FACTOR_SCALE = 1000;

    /** Токенов в миллионе: в них провайдер объявляет надбавку за промпт. */
    private const int TOKENS_IN_MILLION = 1_000_000;

    /** Символов промпта на один токен. */
    private const int CHARACTERS_IN_TOKEN = 3;

    /**
     * Себестоимость генерации в тысячных долях копейки или `null`, если число
     * единиц по выбранным параметрам неизвестно: цену такой генерации
     * приложение объявить не может.
     *
     * @param  int  $unitPrice  цена провайдера за единицу в тысячных долях копейки
     * @param  array<int, ImageSizeData>  $images  размеры изображений результата
     * @param  array<int, ImageGenerationParameterData>  $parameters  выбранные значения параметров
     * @param  int  $inputPixels  площадь исходного изображения, если модель его тарифицирует
     * @param  string  $prompt  промпт: у части моделей его токены входят в счёт
     */
    public static function costThousandths(
        ImagePriceRuleData $rule,
        int $unitPrice,
        array $images,
        array $parameters,
        int $inputPixels = 0,
        string $prompt = '',
    ): ?int {
        $units = self::units(
            rule: $rule,
            images: $images,
            parameters: $parameters,
            inputPixels: $inputPixels,
            prompt: $prompt,
        );

        if (! $units instanceof ImageBillingUnitsData) {
            return null;
        }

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
     * Число токенов промпта: провайдер считает их по тексту, а приложению
     * до запуска известна только его длина.
     */
    public static function promptTokens(string $prompt): int
    {
        return self::divideRoundingUp(dividend: mb_strlen($prompt), divisor: self::CHARACTERS_IN_TOKEN);
    }

    /**
     * Количество единиц тарификации: формула модели, затем множитель
     * по значению параметра, затем надбавка за токены промпта.
     *
     * @param  array<int, ImageSizeData>  $images
     * @param  array<int, ImageGenerationParameterData>  $parameters
     */
    private static function units(
        ImagePriceRuleData $rule,
        array $images,
        array $parameters,
        int $inputPixels,
        string $prompt,
    ): ?ImageBillingUnitsData {
        $base = self::baseUnits(rule: $rule, images: $images, parameters: $parameters, inputPixels: $inputPixels);

        if (! $base instanceof ImageBillingUnitsData) {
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
    ): ?ImageBillingUnitsData {
        return match ($rule->formula) {
            ImagePriceFormula::PerImage => ImageBillingUnitsData::whole(count($images)),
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
    private static function areaUnits(ImagePriceRuleData $rule, array $images, int $inputPixels): ImageBillingUnitsData
    {
        $countedInputPixels = $rule->countsInput ? $inputPixels : 0;

        if (! $rule->roundsAreaUp) {
            return new ImageBillingUnitsData(
                numerator: self::totalPixels($images) + $countedInputPixels,
                denominator: self::PIXELS_IN_MEGAPIXEL,
            );
        }

        $units = 0;

        foreach ($images as $image) {
            $units += self::megapixelsRoundedUp($image->pixels());
        }

        return ImageBillingUnitsData::whole($units + self::megapixelsRoundedUp($countedInputPixels));
    }

    /**
     * Единицы по ступеням площади: каждое изображение попадает в свою ступень.
     *
     * @param  array<int, ImageSizeData>  $images
     */
    private static function steppedUnits(ImagePriceRuleData $rule, array $images): ImageBillingUnitsData
    {
        $units = 0;

        foreach ($images as $image) {
            $units += $rule->unitsForArea($image->pixels());
        }

        return new ImageBillingUnitsData(numerator: $units, denominator: ImagePriceRuleData::UNIT_SCALE);
    }

    /**
     * Единицы модели, у которой первая единица целая, а каждая следующая
     * считается своей долей. Площади исходного изображения и результата
     * складываются до округления и округляются вверх один раз: провайдер
     * тарифицирует их одной величиной, а не порознь.
     *
     * @param  array<int, ImageSizeData>  $images
     */
    private static function firstPlusExtraUnits(ImagePriceRuleData $rule, array $images, int $inputPixels): ImageBillingUnitsData
    {
        $pixels = self::totalPixels($images) + ($rule->countsInput ? $inputPixels : 0);
        $megapixels = max(1, self::megapixelsRoundedUp($pixels));

        return new ImageBillingUnitsData(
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
    private static function matrixUnits(ImagePriceRuleData $rule, array $images, array $parameters): ?ImageBillingUnitsData
    {
        $units = $rule->unitsForValues(self::valuesOf($parameters));

        if ($units === null) {
            return null;
        }

        return new ImageBillingUnitsData(
            numerator: count($images) * $units,
            denominator: ImagePriceRuleData::UNIT_SCALE,
        );
    }

    /**
     * Надбавка за токены промпта. Она есть только у моделей, которые провайдер
     * тарифицирует с учётом текста запроса.
     */
    private static function withPromptTokens(ImagePriceRuleData $rule, ImageBillingUnitsData $units, string $prompt): ImageBillingUnitsData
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
        return self::divideRoundingUp(dividend: $pixels, divisor: self::PIXELS_IN_MEGAPIXEL);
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

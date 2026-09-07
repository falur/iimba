<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Image\ImagePriceMultiplierData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImagePriceStepData;
use App\Enums\ImagePriceFormula;
use App\Models\ImageModel;

/**
 * Формула количества единиц словами: администратор видит, как считается
 * себестоимость генерации, не открывая настройки приложения.
 */
final class ImagePriceRuleSummary
{
    /** Доля единицы, в которой заданы ступени и значения таблицы. */
    private const int UNIT_SCALE = 1000;

    /** Пикселей в мегапикселе: провайдер считает площадь в 2²⁰ пикселей. */
    private const int PIXELS_IN_MEGAPIXEL = 1_048_576;

    public static function of(ImageModel $imageModel): string
    {
        $rule = $imageModel->price_rule;

        if (! $rule instanceof ImagePriceRuleData) {
            return 'формула расчёта не задана: модель недоступна для новых запросов';
        }

        $lines = [self::formula($rule)];

        foreach ($rule->steps as $step) {
            $lines[] = self::step($step);
        }

        foreach ($rule->multipliers as $multiplier) {
            $lines[] = self::multiplier($multiplier);
        }

        if ($rule->matrix !== []) {
            $lines[] = sprintf('таблица сочетаний: %d строк', count($rule->matrix));
        }

        if ($rule->promptTokenUnitsPerMillion > 0) {
            $lines[] = sprintf('надбавка за промпт: %d единиц на миллион токенов', $rule->promptTokenUnitsPerMillion);
        }

        if ($rule->countsInput) {
            $lines[] = 'площадь исходного изображения тарифицируется';
        }

        $lines[] = self::expected($rule);

        return implode(separator: PHP_EOL, array: $lines);
    }

    /**
     * Вид формулы словами, вместе с долей единицы сверх первой и округлением
     * площади там, где они на счёт влияют.
     */
    private static function formula(ImagePriceRuleData $rule): string
    {
        $line = 'единиц: '.$rule->formula->label();

        if ($rule->formula === ImagePriceFormula::FirstPlusExtra) {
            $line .= sprintf(' %d/%d', $rule->extraUnitNumerator, $rule->extraUnitDenominator);
        }

        if ($rule->formula === ImagePriceFormula::PerArea && $rule->roundsAreaUp) {
            $line .= ', площадь округляется вверх';
        }

        return $line;
    }

    /**
     * Ожидаемые единица и цена провайдера: с ними синхронизация сверяет
     * пришедшее, но расчёт всегда идёт по цене провайдера.
     */
    private static function expected(ImagePriceRuleData $rule): string
    {
        return sprintf(
            'ожидается от провайдера: %s по %s за единицу',
            $rule->expectedUnit,
            Money::format(Money::fromThousandths($rule->expectedUnitPrice)),
        );
    }

    private static function step(ImagePriceStepData $step): string
    {
        $megapixels = intdiv(
            num1: $step->maxPixels * self::UNIT_SCALE + self::PIXELS_IN_MEGAPIXEL - 1,
            num2: self::PIXELS_IN_MEGAPIXEL,
        );

        return sprintf('до %s Мп площади: %s единиц', self::amount($megapixels), self::amount($step->units));
    }

    /**
     * Тысячные доли словами: 1500 тысячных — это «1,5».
     */
    private static function amount(int $thousandths): string
    {
        $formatted = number_format(num: $thousandths / self::UNIT_SCALE, decimals: 2, decimal_separator: ',', thousands_separator: '');
        $formatted = rtrim(string: $formatted, characters: '0');

        return rtrim(string: $formatted, characters: ',');
    }

    private static function multiplier(ImagePriceMultiplierData $multiplier): string
    {
        $values = [];

        foreach ($multiplier->values as $value => $factor) {
            $values[] = sprintf('%s ×%s', $value, self::amount($factor));
        }

        return sprintf('%s: %s', $multiplier->parameter->label(), implode(separator: ', ', array: $values));
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Image\ImagePriceMultiplierData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImagePriceTierData;
use App\Enums\ImageBillingUnit;
use App\Models\ImageModel;

/**
 * Правило расчёта цены словами: администратор видит, по какой формуле
 * считается себестоимость генерации, не открывая настройки приложения.
 */
final class ImagePriceRuleSummary
{
    public static function of(ImageModel $imageModel): string
    {
        $rule = $imageModel->price_rule;

        if (! $rule instanceof ImagePriceRuleData) {
            return 'правило расчёта не задано: модель недоступна для новых запросов';
        }

        $lines = [self::basePrice($rule)];

        foreach ($rule->tiers as $tier) {
            $lines[] = self::tier($tier);
        }

        foreach ($rule->multipliers as $multiplier) {
            $lines[] = self::multiplier($multiplier);
        }

        if ($rule->countsInput) {
            $lines[] = 'мегапиксели исходного изображения тарифицируются';
        }

        return implode(separator: PHP_EOL, array: $lines);
    }

    /**
     * Базовая цена единицы тарификации и цена первой единицы, если она иная.
     */
    private static function basePrice(ImagePriceRuleData $rule): string
    {
        $unit = $rule->unit === ImageBillingUnit::Image ? 'изображение' : 'мегапиксель';

        if ($rule->firstPrice !== null && $rule->firstPrice !== $rule->price) {
            return sprintf(
                'первый %s: %s, следующие: %s',
                $unit,
                Money::format(Money::fromThousandths($rule->firstUnitPrice())),
                Money::format(Money::fromThousandths($rule->price)),
            );
        }

        return sprintf('за %s: %s', $unit, Money::format(Money::fromThousandths($rule->price)));
    }

    private static function tier(ImagePriceTierData $tier): string
    {
        return sprintf(
            'до %d Мп площади: %s',
            (int) ceil($tier->maxPixels / 1_000_000),
            Money::format(Money::fromThousandths($tier->price)),
        );
    }

    /**
     * Коэффициент словами: 1500 тысячных — это «×1,5».
     */
    private static function factor(int $factor): string
    {
        $formatted = number_format(num: $factor / 1000, decimals: 2, decimal_separator: ',', thousands_separator: '');
        $formatted = rtrim(string: $formatted, characters: '0');

        return rtrim(string: $formatted, characters: ',');
    }

    private static function multiplier(ImagePriceMultiplierData $multiplier): string
    {
        $values = [];

        foreach ($multiplier->values as $value => $factor) {
            $values[] = sprintf('%s ×%s', $value, self::factor($factor));
        }

        return sprintf('%s: %s', $multiplier->parameter->label(), implode(separator: ', ', array: $values));
    }
}

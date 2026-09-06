<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Image\ImageModelParameterData;
use App\Data\Image\ImagePriceMatrixEntryData;
use App\Data\Image\ImagePriceMultiplierData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImagePriceTierData;
use App\Enums\ImageBillingUnit;
use App\Enums\ImageParameter;
use Illuminate\Config\Repository as Config;

/**
 * Правила расчёта цены моделей изображений. Провайдер публикует формулу только
 * текстом на странице модели, поэтому правило задаётся настройкой приложения,
 * а здесь читается и приводится к внутренним единицам: цены из долларов
 * в тысячные доли копейки.
 */
final class ImagePriceRules
{
    public function __construct(
        private readonly Config $config,
        private readonly UsdPrice $usdPrice,
    ) {}

    /**
     * Правило расчёта модели или `null`, если его нет: такую модель приложение
     * посчитать не умеет и в каталог не импортирует.
     */
    public function forModel(string $modelCode): ?ImagePriceRuleData
    {
        $rule = $this->config->array('fal.pricing')[$modelCode] ?? null;

        if (! is_array($rule)) {
            return null;
        }

        $unit = is_string($rule['unit'] ?? null) ? ImageBillingUnit::tryFrom($rule['unit']) : null;
        $price = $this->price($rule['price'] ?? null);

        if (! $unit instanceof ImageBillingUnit || $price === null) {
            return null;
        }

        return new ImagePriceRuleData(
            unit: $unit,
            price: $price,
            firstPrice: $this->price($rule['first_price'] ?? null),
            tiers: $this->tiers($rule['tiers'] ?? null),
            multipliers: $this->multipliers($rule['multipliers'] ?? null),
            countsInput: (bool) ($rule['counts_input'] ?? false),
            matrix: $this->matrix($rule['matrix'] ?? null),
            values: $this->values($rule['values'] ?? null),
            inputPrice: $this->price($rule['input_price'] ?? null),
        );
    }

    /**
     * Ценовая таблица: цена изображения по сочетанию значений параметров.
     *
     * @return array<int, ImagePriceMatrixEntryData>
     */
    private function matrix(mixed $matrix): array
    {
        if (! is_array($matrix)) {
            return [];
        }

        $parsed = [];

        foreach ($matrix as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $price = $this->price($entry['price'] ?? null);
            $conditions = $this->conditions($entry['when'] ?? null);

            if ($price !== null && $conditions !== []) {
                $parsed[] = new ImagePriceMatrixEntryData(conditions: $conditions, price: $price);
            }
        }

        return $parsed;
    }

    /**
     * Условия строки ценовой таблицы: параметр генерации и его значение.
     *
     * @return array<string, string>
     */
    private function conditions(mixed $when): array
    {
        if (! is_array($when)) {
            return [];
        }

        $conditions = [];

        foreach ($when as $parameter => $value) {
            if (is_string($parameter) && is_string($value) && ImageParameter::tryFrom($parameter) instanceof ImageParameter) {
                $conditions[$parameter] = $value;
            }
        }

        return $conditions;
    }

    /**
     * Значения параметров, цену которых приложение знает: ими правило
     * ограничивает выбор пользователя.
     *
     * @return array<string, array<int, string>>
     */
    private function values(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $parsed = [];

        foreach ($values as $parameter => $allowed) {
            if (! is_string($parameter) || ! is_array($allowed) || ! ImageParameter::tryFrom($parameter) instanceof ImageParameter) {
                continue;
            }

            $allowedValues = array_values(array_filter(
                array: $allowed,
                callback: static fn (mixed $value): bool => is_string($value) && $value !== '',
            ));

            if ($allowedValues !== []) {
                $parsed[$parameter] = $allowedValues;
            }
        }

        return $parsed;
    }

    /**
     * Выводится ли размер изображения из параметров модели: без него нельзя
     * объявить цену там, где она зависит от площади.
     *
     * @param  array<int, ImageModelParameterData>  $parameters
     */
    public static function derivesImageSize(array $parameters): bool
    {
        $names = array_map(
            static fn (ImageModelParameterData $parameter): ImageParameter => $parameter->name,
            $parameters,
        );

        if (in_array(needle: ImageParameter::ImageSize, haystack: $names, strict: true)) {
            return true;
        }

        return in_array(needle: ImageParameter::AspectRatio, haystack: $names, strict: true)
            && in_array(needle: ImageParameter::Resolution, haystack: $names, strict: true);
    }

    /**
     * Цена в тысячных долях копейки из цены в долларах.
     */
    private function price(mixed $usd): ?int
    {
        if (is_int($usd) || is_float($usd)) {
            $usd = (string) $usd;
        }

        return is_string($usd) ? $this->usdPrice->toThousandthsOfKopeck($usd) : null;
    }

    /**
     * Ступени цены по площади результата.
     *
     * @return array<int, ImagePriceTierData>
     */
    private function tiers(mixed $tiers): array
    {
        if (! is_array($tiers)) {
            return [];
        }

        $parsed = [];

        foreach ($tiers as $tier) {
            if (! is_array($tier)) {
                continue;
            }

            $maxPixels = $tier['max_pixels'] ?? null;
            $price = $this->price($tier['price'] ?? null);

            if (is_int($maxPixels) && $maxPixels > 0 && $price !== null) {
                $parsed[] = new ImagePriceTierData(maxPixels: $maxPixels, price: $price);
            }
        }

        usort(array: $parsed, callback: static fn (ImagePriceTierData $first, ImagePriceTierData $second): int => $first->maxPixels <=> $second->maxPixels);

        return $parsed;
    }

    /**
     * Множители цены по значению параметра генерации.
     *
     * @return array<int, ImagePriceMultiplierData>
     */
    private function multipliers(mixed $multipliers): array
    {
        if (! is_array($multipliers)) {
            return [];
        }

        $parsed = [];

        foreach ($multipliers as $parameter => $values) {
            $name = is_string($parameter) ? ImageParameter::tryFrom($parameter) : null;

            if (! $name instanceof ImageParameter || ! is_array($values)) {
                continue;
            }

            $factors = [];

            foreach ($values as $value => $factor) {
                if (is_string($value) && is_int($factor) && $factor > 0) {
                    $factors[$value] = $factor;
                }
            }

            if ($factors !== []) {
                $parsed[] = new ImagePriceMultiplierData(parameter: $name, values: $factors);
            }
        }

        return $parsed;
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Image\ImageModelParameterData;
use App\Data\Image\ImagePriceMatrixEntryData;
use App\Data\Image\ImagePriceMultiplierData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImagePriceStepData;
use App\Enums\ImageParameter;
use App\Enums\ImagePriceFormula;
use Illuminate\Config\Repository as Config;

/**
 * Формулы количества единиц тарификации моделей изображений. Провайдер
 * публикует формулу только текстом на странице модели, поэтому она задаётся
 * настройкой приложения, а здесь читается и приводится к внутренним единицам.
 *
 * Долларов в самих формулах нет: в них попадает только ожидаемая цена
 * провайдера, и она нужна одной лишь сверке.
 */
final class ImagePriceRules
{
    public function __construct(
        private readonly Config $config,
        private readonly UsdPrice $usdPrice,
    ) {}

    /**
     * Формула модели или `null`, если её нет: такую модель приложение
     * посчитать не умеет и в каталог не импортирует.
     */
    public function forModel(string $modelCode): ?ImagePriceRuleData
    {
        $rule = $this->config->array('fal.pricing')[$modelCode] ?? null;

        if (! is_array($rule)) {
            return null;
        }

        $formula = is_string($rule['formula'] ?? null) ? ImagePriceFormula::tryFrom($rule['formula']) : null;
        $expectedUnit = is_string($rule['expected_unit'] ?? null) ? trim($rule['expected_unit']) : '';
        $expectedUnitPrice = $this->price($rule['expected_price'] ?? null);

        if (! $formula instanceof ImagePriceFormula || $expectedUnit === '' || $expectedUnitPrice === null) {
            return null;
        }

        return new ImagePriceRuleData(
            formula: $formula,
            expectedUnit: $expectedUnit,
            expectedUnitPrice: $expectedUnitPrice,
            roundsAreaUp: (bool) ($rule['rounds_area_up'] ?? false),
            extraUnitNumerator: $this->share(share: $rule['extra_unit'] ?? null, key: 'numerator'),
            extraUnitDenominator: $this->share(share: $rule['extra_unit'] ?? null, key: 'denominator'),
            steps: $this->steps($rule['steps'] ?? null),
            multipliers: $this->multipliers($rule['multipliers'] ?? null),
            matrix: $this->matrix($rule['matrix'] ?? null),
            countsInput: (bool) ($rule['counts_input'] ?? false),
            promptTokenUnitsPerMillion: $this->promptTokenUnits($rule['prompt_token_units_per_million'] ?? null),
            values: $this->values($rule['values'] ?? null),
        );
    }

    /**
     * Числитель или знаменатель доли единицы сверх первой. Без доли каждая
     * следующая единица стоит как первая.
     */
    private function share(mixed $share, string $key): int
    {
        if (! is_array($share)) {
            return 1;
        }

        $value = $share[$key] ?? null;

        return is_int($value) && $value > 0 ? $value : 1;
    }

    /**
     * Надбавка за токены промпта: единиц тарификации на миллион токенов.
     */
    private function promptTokenUnits(mixed $units): int
    {
        return is_int($units) && $units > 0 ? $units : 0;
    }

    /**
     * Таблица количества единиц: сколько единиц стоит изображение
     * при сочетании значений параметров.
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

            $units = $entry['units'] ?? null;
            $conditions = $this->conditions($entry['when'] ?? null);

            if (is_int($units) && $units > 0 && $conditions !== []) {
                $parsed[] = new ImagePriceMatrixEntryData(conditions: $conditions, units: $units);
            }
        }

        return $parsed;
    }

    /**
     * Условия строки таблицы: параметр генерации и его значение.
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
     * Ступени количества единиц по площади результата.
     *
     * @return array<int, ImagePriceStepData>
     */
    private function steps(mixed $steps): array
    {
        if (! is_array($steps)) {
            return [];
        }

        $parsed = [];

        foreach ($steps as $step) {
            if (! is_array($step)) {
                continue;
            }

            $maxPixels = $step['max_pixels'] ?? null;
            $units = $step['units'] ?? null;

            if (is_int($maxPixels) && $maxPixels > 0 && is_int($units) && $units > 0) {
                $parsed[] = new ImagePriceStepData(maxPixels: $maxPixels, units: $units);
            }
        }

        usort(array: $parsed, callback: static fn (ImagePriceStepData $first, ImagePriceStepData $second): int => $first->maxPixels <=> $second->maxPixels);

        return $parsed;
    }

    /**
     * Множители количества единиц по значению параметра генерации.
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

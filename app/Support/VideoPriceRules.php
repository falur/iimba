<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Video\VideoModelParameterData;
use App\Data\Video\VideoPriceCombinationData;
use App\Data\Video\VideoPriceMultiplierData;
use App\Data\Video\VideoPriceRuleData;
use App\Enums\VideoParameter;
use App\Enums\VideoPriceFormula;
use Illuminate\Config\Repository as Config;

/**
 * Формулы количества единиц тарификации моделей видео. Провайдер публикует
 * формулу только текстом на странице модели, поэтому она задаётся настройкой
 * приложения, а здесь читается и приводится к внутренним единицам.
 *
 * Долларов в самих формулах нет: в них попадает только ожидаемая цена
 * провайдера, и она нужна одной лишь сверке.
 */
final class VideoPriceRules
{
    public function __construct(
        private readonly Config $config,
        private readonly UsdPrice $usdPrice,
    ) {}

    /**
     * Формула модели или `null`, если её нет: такую модель приложение
     * посчитать не умеет и в каталог не импортирует.
     */
    public function forModel(string $modelCode): ?VideoPriceRuleData
    {
        $rule = $this->config->array('fal.video_pricing')[$modelCode] ?? null;

        if (! is_array($rule)) {
            return null;
        }

        $formula = is_string($rule['formula'] ?? null) ? VideoPriceFormula::tryFrom($rule['formula']) : null;
        $expectedUnit = is_string($rule['expected_unit'] ?? null) ? trim($rule['expected_unit']) : '';
        $expectedUnitPrice = $this->price($rule['expected_price'] ?? null);

        if (! $formula instanceof VideoPriceFormula || $expectedUnit === '' || $expectedUnitPrice === null) {
            return null;
        }

        return new VideoPriceRuleData(
            formula: $formula,
            expectedUnit: $expectedUnit,
            expectedUnitPrice: $expectedUnitPrice,
            multipliers: $this->multipliers($rule['multipliers'] ?? null),
            combinations: $this->combinations($rule['combinations'] ?? null),
            factor: $this->factor($rule['factor'] ?? null),
            framesPerSecond: $this->framesPerSecond($rule['frames_per_second'] ?? null),
            values: $this->values($rule['values'] ?? null),
        );
    }

    /**
     * Постоянный множитель правила. Он нужен там, где цена провайдера
     * в машиночитаемом ответе разошлась с его же объявленным тарифом
     * и не зависит ни от одного параметра генерации.
     */
    private function factor(mixed $factor): int
    {
        return is_int($factor) && $factor > 0 ? $factor : VideoPriceMultiplierData::NEUTRAL_FACTOR;
    }

    /**
     * Частота кадров, по которой провайдер считает токены результата.
     */
    private function framesPerSecond(mixed $framesPerSecond): int
    {
        return is_int($framesPerSecond) && $framesPerSecond > 0 ? $framesPerSecond : 0;
    }

    /**
     * Множители по сочетанию значений параметров.
     *
     * @return array<int, VideoPriceCombinationData>
     */
    private function combinations(mixed $combinations): array
    {
        if (! is_array($combinations)) {
            return [];
        }

        $parsed = [];

        foreach ($combinations as $combination) {
            if (! is_array($combination)) {
                continue;
            }

            $factor = $combination['factor'] ?? null;
            $conditions = $this->conditions($combination['when'] ?? null);

            if (is_int($factor) && $factor > 0 && $conditions !== []) {
                $parsed[] = new VideoPriceCombinationData(conditions: $conditions, factor: $factor);
            }
        }

        return $parsed;
    }

    /**
     * Условия сочетания: параметр генерации и его значение.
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
            if (is_string($parameter) && is_string($value) && VideoParameter::tryFrom($parameter) instanceof VideoParameter) {
                $conditions[$parameter] = $value;
            }
        }

        return $conditions;
    }

    /**
     * Выводится ли длительность ролика из параметров модели: без неё нельзя
     * объявить цену там, где она зависит от числа секунд.
     *
     * @param  array<int, VideoModelParameterData>  $parameters
     */
    public static function derivesDuration(array $parameters): bool
    {
        foreach ($parameters as $parameter) {
            if ($parameter->name === VideoParameter::Duration) {
                return true;
            }
        }

        return false;
    }

    /**
     * Выводится ли размер кадра из параметров модели: расчёту по токенам нужны
     * и разрешение, и соотношение сторон — по ним считается ширина и высота.
     *
     * @param  array<int, VideoModelParameterData>  $parameters
     */
    public static function derivesFrameSize(array $parameters): bool
    {
        $names = array_map(
            static fn (VideoModelParameterData $parameter): VideoParameter => $parameter->name,
            $parameters,
        );

        return in_array(needle: VideoParameter::Resolution, haystack: $names, strict: true)
            && in_array(needle: VideoParameter::AspectRatio, haystack: $names, strict: true);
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
     * Множители количества единиц по значению параметра генерации.
     *
     * @return array<int, VideoPriceMultiplierData>
     */
    private function multipliers(mixed $multipliers): array
    {
        if (! is_array($multipliers)) {
            return [];
        }

        $parsed = [];

        foreach ($multipliers as $parameter => $values) {
            $name = is_string($parameter) ? VideoParameter::tryFrom($parameter) : null;

            if (! $name instanceof VideoParameter || ! is_array($values)) {
                continue;
            }

            $factors = [];

            foreach ($values as $value => $factor) {
                if (is_string($value) && is_int($factor) && $factor > 0) {
                    $factors[$value] = $factor;
                }
            }

            if ($factors !== []) {
                $parsed[] = new VideoPriceMultiplierData(parameter: $name, values: $factors);
            }
        }

        return $parsed;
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
            if (! is_string($parameter) || ! is_array($allowed) || ! VideoParameter::tryFrom($parameter) instanceof VideoParameter) {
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
}

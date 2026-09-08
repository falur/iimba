<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Billing\BillingUnitsData;
use App\Data\Video\VideoGenerationParameterData;
use App\Data\Video\VideoPriceRuleData;
use App\Enums\VideoParameter;
use App\Enums\VideoPriceFormula;

/**
 * Количество единиц тарификации генерации видео. Деньгами отсюда не считают —
 * цену за единицу, наценку и расхождение со счётом знает общий денежный
 * аппарат `MediaPricing`, — а здесь живёт только то, что зависит
 * от длительности ролика и выбранных настроек.
 *
 * Число единиц остаётся обыкновенной дробью: тысячи токенов в целые единицы
 * не укладываются, а денежный расчёт обязан быть целочисленным.
 */
final class VideoPricing
{
    /** Доля, в которой задан множитель по значению параметра. */
    private const int FACTOR_SCALE = 1000;

    /** Токенов в тысяче: в них провайдер объявляет цену за единицу. */
    private const int TOKENS_IN_KILOTOKEN = 1000;

    /** Делитель формулы токенов, объявленной провайдером. */
    private const int TOKEN_DIVISOR = 1024;

    /**
     * Количество единиц тарификации: формула модели, затем множители
     * по значению параметра и по сочетанию значений. `null` — число единиц
     * по выбранным параметрам неизвестно: цену такой генерации приложение
     * объявить не может.
     *
     * @param  int  $durationSeconds  заказанная длительность ролика
     * @param  array<int, VideoGenerationParameterData>  $parameters  выбранные значения параметров
     */
    public static function units(
        VideoPriceRuleData $rule,
        int $durationSeconds,
        array $parameters,
    ): ?BillingUnitsData {
        $base = self::baseUnits(rule: $rule, durationSeconds: $durationSeconds, parameters: $parameters);

        if (! $base instanceof BillingUnitsData) {
            return null;
        }

        return $base->multipliedBy(
            numerator: self::factor(rule: $rule, parameters: $parameters),
            denominator: self::FACTOR_SCALE,
        );
    }

    /**
     * Количество единиц по виду формулы, до множителей.
     *
     * @param  array<int, VideoGenerationParameterData>  $parameters
     */
    private static function baseUnits(
        VideoPriceRuleData $rule,
        int $durationSeconds,
        array $parameters,
    ): ?BillingUnitsData {
        return match ($rule->formula) {
            VideoPriceFormula::PerSecond => $durationSeconds > 0
                ? BillingUnitsData::whole($durationSeconds)
                : null,
            VideoPriceFormula::PerVideo => BillingUnitsData::whole(1),
            VideoPriceFormula::PerKilotoken => self::tokenUnits(
                rule: $rule,
                durationSeconds: $durationSeconds,
                parameters: $parameters,
            ),
        };
    }

    /**
     * Единицы модели, тарифицируемой по токенам результата. Провайдер выводит
     * их из площади кадра, длительности и частоты кадров, а цену объявляет
     * за тысячу токенов — поэтому знаменатель несёт и делитель формулы,
     * и тысячу.
     *
     * @param  array<int, VideoGenerationParameterData>  $parameters
     */
    private static function tokenUnits(
        VideoPriceRuleData $rule,
        int $durationSeconds,
        array $parameters,
    ): ?BillingUnitsData {
        $pixels = VideoFrameSize::pixelsFor(
            resolution: self::valueOf(parameters: $parameters, name: VideoParameter::Resolution),
            aspectRatio: self::valueOf(parameters: $parameters, name: VideoParameter::AspectRatio),
        );

        if ($pixels === null || $durationSeconds <= 0 || $rule->framesPerSecond <= 0) {
            return null;
        }

        return (new BillingUnitsData(
            numerator: $pixels * $durationSeconds * $rule->framesPerSecond,
            denominator: self::TOKEN_DIVISOR * self::TOKENS_IN_KILOTOKEN,
        ))->reduced();
    }

    /**
     * Произведение множителей правила по выбранным значениям параметров,
     * в тысячных долях. Постоянный множитель правила входит в него наравне
     * с остальными: у части моделей цена платформенного API разошлась
     * с объявленным тарифом сама по себе, без всяких настроек.
     *
     * @param  array<int, VideoGenerationParameterData>  $parameters
     */
    private static function factor(VideoPriceRuleData $rule, array $parameters): int
    {
        $factor = $rule->factor;

        foreach ($rule->multipliers as $multiplier) {
            $factor = intdiv(
                num1: $factor * $multiplier->factorFor(self::valueOf(parameters: $parameters, name: $multiplier->parameter)),
                num2: self::FACTOR_SCALE,
            );
        }

        return intdiv(
            num1: $factor * $rule->combinationFactor(self::valuesOf($parameters)),
            num2: self::FACTOR_SCALE,
        );
    }

    /**
     * Выбранное значение параметра.
     *
     * @param  array<int, VideoGenerationParameterData>  $parameters
     */
    private static function valueOf(array $parameters, VideoParameter $name): ?string
    {
        foreach ($parameters as $parameter) {
            if ($parameter->name === $name) {
                return $parameter->value;
            }
        }

        return null;
    }

    /**
     * Выбранные значения параметров, разложенные по имени параметра.
     *
     * @param  array<int, VideoGenerationParameterData>  $parameters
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
}

<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Audio\AudioPriceRuleData;
use App\Data\Billing\BillingUnitsData;
use App\Enums\AudioPriceFormula;

/**
 * Количество единиц тарификации генерации аудио. Деньгами отсюда не считают —
 * цену за единицу, наценку и расхождение со счётом знает общий денежный
 * аппарат `MediaPricing`, — а здесь живёт только то, что зависит от длины
 * введённого текста и заказанной длительности.
 *
 * Число единиц остаётся обыкновенной дробью: ни знаки в тысячи, ни секунды
 * в минуты нацело не укладываются, а денежный расчёт обязан быть
 * целочисленным.
 */
final class AudioPricing
{
    /** Знаков в единице тарификации моделей озвучки. */
    private const int CHARACTERS_IN_UNIT = 1000;

    /** Секунд в минуте: в минутах часть моделей объявляет цену за единицу. */
    private const int SECONDS_IN_MINUTE = 60;

    /**
     * Количество единиц тарификации. `null` — число единиц по введённым
     * данным неизвестно: цену такой генерации приложение объявить не может.
     *
     * @param  int  $promptCharacters  длина введённого текста в знаках
     * @param  int|null  $durationSeconds  заказанная длительность, если модель её предлагает
     */
    public static function units(
        AudioPriceRuleData $rule,
        int $promptCharacters,
        ?int $durationSeconds,
    ): ?BillingUnitsData {
        return match ($rule->formula) {
            AudioPriceFormula::PerKilocharacter => $promptCharacters > 0
                ? (new BillingUnitsData(numerator: $promptCharacters, denominator: self::CHARACTERS_IN_UNIT))->reduced()
                : null,
            AudioPriceFormula::PerSecond => $durationSeconds !== null && $durationSeconds > 0
                ? BillingUnitsData::whole($durationSeconds)
                : null,
            AudioPriceFormula::PerMinute => $durationSeconds !== null && $durationSeconds > 0
                ? (new BillingUnitsData(numerator: $durationSeconds, denominator: self::SECONDS_IN_MINUTE))->reduced()
                : null,
            AudioPriceFormula::PerGeneration => BillingUnitsData::whole(1),
        };
    }
}

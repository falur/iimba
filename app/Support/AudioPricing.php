<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Audio\AudioPriceRuleData;
use App\Data\Billing\BillingUnitsData;
use App\Enums\AudioPriceFormula;

/**
 * Количество единиц тарификации генерации аудио и себестоимость по ним.
 * Наценку и расхождение со счётом провайдера считает общий денежный аппарат
 * `MediaPricing`, а здесь живёт то, что зависит от длины введённого текста,
 * длительности и числа ступеней запроса.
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
     * Себестоимость генерации в тысячных долях копейки. У двухступенчатой
     * модели ступени складываются: подготовка считается по длительности
     * образца, а основная ступень — по своей формуле. `null` — посчитать
     * нечем, и объявить цену такой генерации приложение не может.
     *
     * Округление идёт по каждой ступени отдельно: провайдер выставляет счёт
     * за каждое обращение и округляет его сам, поэтому сумма округлённых
     * ступеней ближе к факту, чем округление их суммы.
     *
     * @param  int  $unitPrice  цена провайдера за единицу в тысячных долях копейки
     * @param  AudioPriceRuleData|null  $preparationRule  формула ступени подготовки, если она есть
     * @param  int|null  $preparationUnitPrice  цена провайдера за единицу подготовки
     * @param  int  $promptCharacters  длина введённого текста в знаках
     * @param  int|null  $durationSeconds  длительность: заказанная либо прочитанная из исходного файла
     */
    public static function costThousandths(
        AudioPriceRuleData $rule,
        int $unitPrice,
        ?AudioPriceRuleData $preparationRule,
        ?int $preparationUnitPrice,
        int $promptCharacters,
        ?int $durationSeconds,
    ): ?int {
        $units = self::units(rule: $rule, promptCharacters: $promptCharacters, durationSeconds: $durationSeconds);

        if (! $units instanceof BillingUnitsData) {
            return null;
        }

        $cost = MediaPricing::costThousandths(units: $units, unitPrice: $unitPrice);

        if (! $preparationRule instanceof AudioPriceRuleData) {
            return $cost;
        }

        if ($preparationUnitPrice === null) {
            return null;
        }

        $preparationUnits = self::units(
            rule: $preparationRule,
            promptCharacters: $promptCharacters,
            durationSeconds: $durationSeconds,
        );

        if (! $preparationUnits instanceof BillingUnitsData) {
            return null;
        }

        return $cost + MediaPricing::costThousandths(units: $preparationUnits, unitPrice: $preparationUnitPrice);
    }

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

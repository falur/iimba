<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Audio\AudioPriceRuleData;
use App\Data\Billing\BillingUnitsData;
use App\Enums\AudioPriceFormula;
use App\Enums\AudioRangeForm;
use App\Models\AudioModel;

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
     * модели ступени складываются: подготовка берётся за сам снимок голоса
     * своей формулой — длина образца на неё не влияет, — а основная ступень
     * считается по своей. `null` — посчитать нечем, и объявить цену такой
     * генерации приложение не может.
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
     * Модели, берущей не меньше целой единицы, начатая единица считается
     * целой: провайдер за три секунды музыки выставляет счёт как за минуту,
     * и дробь оставила бы объявленную цену в разы ниже факта. Модель,
     * берущая только за законченные единицы, считает наоборот — начатая
     * отбрасывается, — и от даровой генерации её бережёт наименьший счёт.
     *
     * Порядок дальше тот же, в каком считает провайдер: сперва единицы
     * умножаются на число оплачиваемых вариантов, потом к готовому счёту
     * прибавляется приписка за выданное сверх заказанного — провайдер
     * округляет вверх весь счёт разом, а не каждый вариант по отдельности, —
     * и уже готовый счёт поднимается до наименьшего, который провайдер
     * выставляет: наименьший счёт объявлен для всего запроса, а не для
     * одного его варианта.
     *
     * @param  int  $promptCharacters  длина введённого текста в знаках
     * @param  int|null  $durationSeconds  заказанная длительность, если модель её предлагает
     */
    public static function units(
        AudioPriceRuleData $rule,
        int $promptCharacters,
        ?int $durationSeconds,
    ): ?BillingUnitsData {
        $units = match ($rule->formula) {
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

        if (! $units instanceof BillingUnitsData) {
            return null;
        }

        if ($rule->billsWholeUnits) {
            $units = BillingUnitsData::whole(MediaPricing::divideRoundingUp(
                dividend: $units->numerator,
                divisor: $units->denominator,
            ));
        } elseif ($rule->billsCompletedUnits) {
            $units = BillingUnitsData::whole(intdiv(num1: $units->numerator, num2: $units->denominator));
        }

        if ($rule->billedSamples > 1) {
            $units = $units->multipliedBy(numerator: $rule->billedSamples, denominator: 1);
        }

        if ($rule->billedExtraUnits > 0) {
            $units = $units->plus(numerator: $rule->billedExtraUnits, denominator: 1);
        }

        return $units->numerator < $rule->billedMinUnits * $units->denominator
            ? BillingUnitsData::whole($rule->billedMinUnits)
            : $units;
    }

    /**
     * Длительность в секундах, которая идёт в число единиц тарификации.
     * Обычно это прочитанная или заказанная длительность, но у моделей,
     * объявивших источником пару чисел операции, — заказанная ею работа:
     * достроенные до начала и после конца секунды у продления и длина
     * заменяемого участка у достройки внутри записи. Провайдер выставляет
     * счёт именно за неё, а исходная запись целиком в счёт не входит.
     *
     * `null` — считать нечем: пара чисел не заполнена или заказывает нулевую
     * работу, и цену такой генерации объявить нельзя.
     *
     * Правило живёт одним местом: по нему считают и объявленная пользователю
     * цена, и удержание, и списание по результату.
     */
    public static function billedSeconds(
        AudioModel $audioModel,
        ?int $durationSeconds,
        ?int $rangeStartSeconds,
        ?int $rangeEndSeconds,
    ): ?int {
        if (! $audioModel->duration_source->isRange()) {
            return $durationSeconds;
        }

        $seconds = $audioModel->rangeForm() === AudioRangeForm::Segment
            ? ($rangeEndSeconds ?? 0) - ($rangeStartSeconds ?? 0)
            : ($rangeStartSeconds ?? 0) + ($rangeEndSeconds ?? 0);

        return $seconds > 0 ? $seconds : null;
    }
}

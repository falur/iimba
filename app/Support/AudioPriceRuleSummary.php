<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Audio\AudioPriceRuleData;
use App\Models\AudioModel;

/**
 * Формула количества единиц словами: администратор видит, как считается
 * себестоимость генерации аудио, не открывая перечень приложения.
 */
final class AudioPriceRuleSummary
{
    public static function of(AudioModel $audioModel): string
    {
        $rule = $audioModel->price_rule;

        if (! $rule instanceof AudioPriceRuleData) {
            return 'формула расчёта не задана: модель недоступна для новых запросов';
        }

        $lines = [$rule->formula->label()];

        if ($rule->billsWholeUnits) {
            $lines[] = 'провайдер берёт не меньше целой единицы: начатая считается целой';
        }

        if ($rule->billsCompletedUnits) {
            $lines[] = 'провайдер берёт только за законченные единицы: начатая в счёт не идёт';
        }

        if ($rule->billedSamples > 1) {
            $lines[] = sprintf(
                'провайдер делает за запрос и выставляет счёт за столько вариантов: %d; пользователю уходит первый',
                $rule->billedSamples,
            );
        }

        if ($rule->billedExtraUnits > 0) {
            $lines[] = sprintf(
                'провайдер приписывает к счёту сверх заказанного столько единиц: %d — выданное округляется вверх',
                $rule->billedExtraUnits,
            );
        }

        if ($rule->billedMinUnits > 0) {
            $lines[] = sprintf(
                'меньше этого числа единиц провайдер за запрос не берёт: %d',
                $rule->billedMinUnits,
            );
        }

        if ($audioModel->offersDuration()) {
            $lines[] = sprintf(
                'длительность: от %d до %d с, полем %s',
                (int) $audioModel->duration_min,
                (int) $audioModel->duration_max,
                (string) $audioModel->duration_field,
            );
        }

        if ($audioModel->max_prompt_characters !== null) {
            $lines[] = sprintf('предел длины текста: %d знаков', $audioModel->max_prompt_characters);
        }

        $lines[] = sprintf(
            'ожидаемая цена провайдера: %s за %s',
            Money::format(Money::fromThousandths($rule->expectedUnitPrice)),
            $rule->expectedUnit,
        );

        if (self::divergesFromProvider(audioModel: $audioModel, rule: $rule)) {
            $lines[] = sprintf(
                'расхождение: провайдер отдаёт %s за %s',
                Money::format(Money::fromThousandths((int) $audioModel->provider_unit_price)),
                (string) $audioModel->provider_billing_unit,
            );
        }

        return implode(separator: PHP_EOL, array: $lines);
    }

    /**
     * Разошлись ли пришедшие от провайдера единица или цена с объявленными
     * формулой. Расхождение модель не гасит — расчёт всё равно идёт по цене
     * провайдера, — но администратор о нём знать обязан.
     */
    private static function divergesFromProvider(AudioModel $audioModel, AudioPriceRuleData $rule): bool
    {
        if ($audioModel->provider_unit_price === null || $audioModel->provider_billing_unit === null) {
            return false;
        }

        return $audioModel->provider_unit_price !== $rule->expectedUnitPrice
            || mb_strtolower($audioModel->provider_billing_unit) !== mb_strtolower($rule->expectedUnit);
    }
}

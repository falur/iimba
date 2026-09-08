<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Video\VideoPriceCombinationData;
use App\Data\Video\VideoPriceMultiplierData;
use App\Data\Video\VideoPriceRuleData;
use App\Models\VideoModel;

/**
 * Формула количества единиц словами: администратор видит, как считается
 * себестоимость генерации видео, не открывая настройки приложения.
 */
final class VideoPriceRuleSummary
{
    /** Доля, в которой заданы множители. */
    private const int FACTOR_SCALE = 1000;

    public static function of(VideoModel $videoModel): string
    {
        $rule = $videoModel->price_rule;

        if (! $rule instanceof VideoPriceRuleData) {
            return 'формула расчёта не задана: модель недоступна для новых запросов';
        }

        $lines = [$rule->formula->label()];

        if ($rule->framesPerSecond > 0) {
            $lines[] = sprintf('частота кадров в расчёте токенов: %d', $rule->framesPerSecond);
        }

        if ($rule->factor !== self::FACTOR_SCALE) {
            $lines[] = sprintf('постоянный множитель: ×%s', self::factor($rule->factor));
        }

        foreach ($rule->multipliers as $multiplier) {
            $lines[] = self::multiplier($multiplier);
        }

        foreach ($rule->combinations as $combination) {
            $lines[] = self::combination($combination);
        }

        $lines[] = sprintf(
            'ожидаемая цена провайдера: %s за %s',
            Money::format(Money::fromThousandths($rule->expectedUnitPrice)),
            $rule->expectedUnit,
        );

        return implode(separator: PHP_EOL, array: $lines);
    }

    /**
     * Множитель по значению параметра словами.
     */
    private static function multiplier(VideoPriceMultiplierData $multiplier): string
    {
        $values = [];

        foreach ($multiplier->values as $value => $factor) {
            $values[] = sprintf('%s — ×%s', $value, self::factor($factor));
        }

        return sprintf('%s: %s', $multiplier->parameter->label(), implode(separator: ', ', array: $values));
    }

    /**
     * Множитель по сочетанию значений словами.
     */
    private static function combination(VideoPriceCombinationData $combination): string
    {
        $conditions = [];

        foreach ($combination->conditions as $parameter => $value) {
            $conditions[] = sprintf('%s = %s', $parameter, $value);
        }

        return sprintf(
            'при %s: ×%s',
            implode(separator: ' и ', array: $conditions),
            self::factor($combination->factor),
        );
    }

    /**
     * Множитель тысячных долей человеческой записью.
     */
    private static function factor(int $factor): string
    {
        $whole = intdiv(num1: $factor, num2: self::FACTOR_SCALE);
        $fraction = $factor % self::FACTOR_SCALE;

        return $fraction === 0
            ? (string) $whole
            : rtrim(string: sprintf('%d.%03d', $whole, $fraction), characters: '0');
    }
}

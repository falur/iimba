<?php

declare(strict_types=1);

namespace App\Integrations\OpenRouter;

use Illuminate\Config\Repository as Config;

/**
 * Перевод цен OpenRouter в нашу единицу. Провайдер отдаёт цену строкой
 * в долларах за один токен, приложение хранит её целым числом тысячных долей
 * копейки за 1 000 000 токенов. Расчёт идёт средствами bcmath: `float`
 * к ценам моделей не применяется.
 */
final class OpenRouterPriceConverter
{
    /** Точность промежуточных вычислений: цена одного токена — доли миллионной доллара. */
    private const int SCALE = 30;

    public function __construct(private readonly Config $config) {}

    /**
     * Цена за 1 000 000 токенов в тысячных долях копейки. Нечисловая
     * и отрицательная цена — не цена: такая модель в каталог не попадает.
     */
    public function toThousandthsOfKopeckPerMillionTokens(string $usdPerToken): ?int
    {
        if (! is_numeric($usdPerToken)) {
            return null;
        }

        $decimal = $this->toDecimalNotation($usdPerToken);

        if (bccomp(num1: $decimal, num2: '0', scale: self::SCALE) < 0) {
            return null;
        }

        return (int) $this->ceilToInteger(
            bcmul(num1: $decimal, num2: $this->multiplier(), scale: self::SCALE),
        );
    }

    /**
     * 1 000 000 токенов × курс доллара в копейках × 1000 долей копейки.
     *
     * @return numeric-string
     */
    private function multiplier(): string
    {
        $usdRateKopecks = (string) $this->config->integer('billing.usd_rate_kopecks');

        return bcmul(num1: bcmul(num1: '1000000', num2: $usdRateKopecks, scale: 0), num2: '1000', scale: 0);
    }

    /**
     * bcmath не понимает экспоненциальную запись, а провайдер иногда отдаёт
     * цену именно так. Порядок раскрывается умножением и делением на степень
     * десяти, чтобы не переводить цену во `float`.
     *
     * @param  numeric-string  $value
     * @return numeric-string
     */
    private function toDecimalNotation(string $value): string
    {
        $exponentPosition = stripos(haystack: $value, needle: 'e');

        if ($exponentPosition === false) {
            return $value;
        }

        $mantissa = substr(string: $value, offset: 0, length: $exponentPosition);
        $exponent = (int) substr(string: $value, offset: $exponentPosition + 1);

        if (! is_numeric($mantissa)) {
            return '0';
        }

        $power = bcpow(num: '10', exponent: (string) abs($exponent), scale: self::SCALE);

        return $exponent >= 0
            ? bcmul(num1: $mantissa, num2: $power, scale: self::SCALE)
            : bcdiv(num1: $mantissa, num2: $power, scale: self::SCALE);
    }

    /**
     * Округление вверх до целого: расхождение всегда в нашу пользу.
     *
     * @param  numeric-string  $value
     * @return numeric-string
     */
    private function ceilToInteger(string $value): string
    {
        $truncated = bcadd(num1: $value, num2: '0', scale: 0);

        return bccomp(num1: $value, num2: $truncated, scale: self::SCALE) === 1
            ? bcadd(num1: $truncated, num2: '1', scale: 0)
            : $truncated;
    }
}

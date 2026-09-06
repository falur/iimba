<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Config\Repository as Config;

/**
 * Перевод цен провайдера в нашу единицу. Провайдеры публикуют цены в долларах,
 * приложение хранит их целым числом тысячных долей копейки. Расчёт идёт
 * средствами bcmath: `float` к ценам моделей не применяется.
 */
final class UsdPrice
{
    /** Точность промежуточных вычислений: цена единицы бывает долями цента. */
    private const int SCALE = 30;

    /** Тысячных долей копейки в копейке. */
    private const int THOUSANDTHS_IN_KOPECK = 1000;

    /** Нано-долларов в долларе: в них провайдер отдаёт итог счёта. */
    private const int NANO_IN_USD = 1_000_000_000;

    public function __construct(private readonly Config $config) {}

    /**
     * Цена в долларах в тысячные доли копейки. Нечисловая и отрицательная
     * цена — не цена.
     */
    public function toThousandthsOfKopeck(string $usd): ?int
    {
        if (! is_numeric($usd)) {
            return null;
        }

        $decimal = $this->toDecimalNotation($usd);

        if (bccomp(num1: $decimal, num2: '0', scale: self::SCALE) < 0) {
            return null;
        }

        return (int) $this->ceilToInteger(
            bcmul(num1: $decimal, num2: $this->multiplier(), scale: self::SCALE),
        );
    }

    /**
     * Итог счёта в нано-долларах в тысячные доли копейки. Провайдер отдаёт
     * его целым числом, поэтому перевод идёт целочисленно с округлением вверх:
     * `float` к денежным величинам не применяется.
     */
    public function fromNanoUsd(int $nanoUsd): int
    {
        if ($nanoUsd <= 0) {
            return 0;
        }

        $divisor = intdiv(num1: self::NANO_IN_USD, num2: self::THOUSANDTHS_IN_KOPECK);

        return intdiv(
            num1: $nanoUsd * $this->config->integer('billing.usd_rate_kopecks') + $divisor - 1,
            num2: $divisor,
        );
    }

    /**
     * Курс доллара в копейках × 1000 долей копейки.
     *
     * @return numeric-string
     */
    private function multiplier(): string
    {
        $usdRateKopecks = (string) $this->config->integer('billing.usd_rate_kopecks');

        return bcmul(num1: $usdRateKopecks, num2: (string) self::THOUSANDTHS_IN_KOPECK, scale: 0);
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

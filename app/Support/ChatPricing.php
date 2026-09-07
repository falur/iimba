<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Ценообразование чата. Цены модели хранятся в тысячных долях копейки
 * за 1 000 000 токенов, суммы — в копейках. По ценам каталога считаются
 * объявленная цена и удержание, а списание — по себестоимости, пришедшей
 * от провайдера. Все расчёты целочисленные с округлением вверх:
 * расхождение всегда в нашу пользу.
 */
final class ChatPricing
{
    /** Токенов, за которые показывается цена пользователю. */
    public const int PRICE_TOKENS = 1000;

    /** Токенов, за которые задана цена модели. */
    private const int PRICE_UNIT_TOKENS = 1_000_000;

    /** Тысячных долей копейки в копейке. */
    private const int THOUSANDTHS_IN_KOPECK = 1000;

    /** Знаков текста на один токен в оценке сверху. */
    private const int CHARACTERS_PER_TOKEN = 2;

    /** Служебная надбавка к оценке каждого сообщения, токенов. */
    private const int MESSAGE_TOKEN_OVERHEAD = 8;

    /**
     * Цена за 1000 токенов в копейках с учётом наценки: столько пользователь
     * платит за тысячу токенов выбранной модели.
     */
    public static function pricePer1000Tokens(int $pricePerMillionTokens, int $markupPercent): int
    {
        return self::amountFor(tokens: self::PRICE_TOKENS, pricePerMillionTokens: $pricePerMillionTokens, markupPercent: $markupPercent);
    }

    /**
     * Оценка числа входящих токенов текста. Считается приблизительно и с запасом
     * в большую сторону: точное число известно только провайдеру.
     */
    public static function estimateTokens(string $text): int
    {
        return self::divideRoundingUp(dividend: mb_strlen($text), divisor: self::CHARACTERS_PER_TOKEN)
            + self::MESSAGE_TOKEN_OVERHEAD;
    }

    /**
     * Сумма удержания: оценка входящих токенов с наценкой плюс фиксированная
     * надбавка, покрывающая расхождение оценки с фактом.
     */
    public static function holdAmount(
        int $promptEstimate,
        int $inputPricePerMillionTokens,
        int $markupPercent,
        int $surchargeKopecks,
    ): int {
        return self::amountFor(tokens: $promptEstimate, pricePerMillionTokens: $inputPricePerMillionTokens, markupPercent: $markupPercent)
            + $surchargeKopecks;
    }

    /**
     * Сумма списания с пользователя в копейках: себестоимость с наценкой.
     * Себестоимость запроса приходит от провайдера вместе с ответом,
     * поэтому по ценам каталога она не считается.
     */
    public static function chargedAmount(int $costThousandths, int $markupPercent): int
    {
        return self::divideRoundingUp(
            dividend: $costThousandths * (100 + $markupPercent),
            divisor: 100 * self::THOUSANDTHS_IN_KOPECK,
        );
    }

    /**
     * Стоимость заданного числа токенов в копейках с наценкой.
     */
    private static function amountFor(int $tokens, int $pricePerMillionTokens, int $markupPercent): int
    {
        return self::divideRoundingUp(
            dividend: $tokens * $pricePerMillionTokens * (100 + $markupPercent),
            divisor: self::PRICE_UNIT_TOKENS * 100 * self::THOUSANDTHS_IN_KOPECK,
        );
    }

    /**
     * Целочисленное деление с округлением вверх. Отрицательных величин здесь
     * не бывает: и цены, и число токенов неотрицательны.
     */
    private static function divideRoundingUp(int $dividend, int $divisor): int
    {
        return intdiv(num1: $dividend + $divisor - 1, num2: $divisor);
    }
}

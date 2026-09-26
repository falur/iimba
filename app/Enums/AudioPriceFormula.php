<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Вид формулы количества единиц тарификации аудио. Цену за единицу даёт
 * провайдер, а число единиц выводит приложение: свою формулу провайдер
 * публикует только текстом на странице модели.
 *
 * Вид следует из единицы, которую отдал провайдер: `1000 characters` —
 * за тысячу знаков, `seconds` — за секунду, `minutes` — за минуту,
 * `audios` и `generations` — за генерацию.
 */
enum AudioPriceFormula: string
{
    /** Единиц столько, сколько тысяч знаков во введённом тексте. */
    case PerKilocharacter = 'per_kilocharacter';

    /** Единиц столько, сколько секунд в заказанной длительности. */
    case PerSecond = 'per_second';

    /** Единиц столько, сколько минут в заказанной длительности. */
    case PerMinute = 'per_minute';

    /** Одна единица за генерацию: ни длительность, ни текст на неё не влияют. */
    case PerGeneration = 'per_generation';

    /**
     * Название формулы для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::PerKilocharacter => 'за тысячу знаков текста',
            self::PerSecond => 'за секунду звучания',
            self::PerMinute => 'за минуту звучания',
            self::PerGeneration => 'за генерацию целиком',
        };
    }

    /**
     * Нужна ли формуле длительность. Модель, длительность которой взять
     * неоткуда, такую формулу посчитать не даёт.
     */
    public function requiresDuration(): bool
    {
        return match ($this) {
            self::PerSecond, self::PerMinute => true,
            self::PerKilocharacter, self::PerGeneration => false,
        };
    }

    /**
     * Нужна ли формуле длина введённого текста.
     */
    public function requiresPromptLength(): bool
    {
        return $this === self::PerKilocharacter;
    }
}

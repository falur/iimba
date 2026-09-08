<?php

declare(strict_types=1);

namespace App\Data\Video;

use App\Enums\VideoParameter;
use Spatie\LaravelData\Data;

/**
 * Множитель количества единиц по значению параметра генерации: за крупное
 * разрешение и за звук провайдер берёт кратно больше базовой цены модели.
 * Коэффициент хранится в тысячных долях, чтобы расчёт оставался целочисленным:
 * 1000 — базовая цена, 1500 — полуторная, 2000 — двойная.
 */
final class VideoPriceMultiplierData extends Data
{
    /** Коэффициент, не меняющий цену. */
    public const int NEUTRAL_FACTOR = 1000;

    /**
     * @param  array<string, int>  $values  значение параметра и его коэффициент в тысячных долях
     */
    public function __construct(
        public VideoParameter $parameter,
        public array $values,
    ) {}

    /**
     * Коэффициент для выбранного значения параметра. Неизвестное значение
     * цену не меняет.
     */
    public function factorFor(?string $value): int
    {
        if ($value === null) {
            return self::NEUTRAL_FACTOR;
        }

        return $this->values[$value] ?? self::NEUTRAL_FACTOR;
    }
}

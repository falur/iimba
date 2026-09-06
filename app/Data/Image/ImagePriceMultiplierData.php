<?php

declare(strict_types=1);

namespace App\Data\Image;

use App\Enums\ImageParameter;
use Spatie\LaravelData\Data;

/**
 * Множитель цены по значению параметра генерации: провайдер берёт за крупное
 * разрешение или более качественный режим кратно больше базовой цены.
 * Коэффициент хранится в тысячных долях, чтобы расчёт оставался целочисленным:
 * 1000 — базовая цена, 1500 — полуторная, 750 — три четверти.
 */
final class ImagePriceMultiplierData extends Data
{
    /**
     * @param  array<string, int>  $values  значение параметра и его коэффициент в тысячных долях
     */
    public function __construct(
        public ImageParameter $parameter,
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

    /** Коэффициент, не меняющий цену. */
    public const int NEUTRAL_FACTOR = 1000;
}

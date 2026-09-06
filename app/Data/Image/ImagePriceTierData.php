<?php

declare(strict_types=1);

namespace App\Data\Image;

use Spatie\LaravelData\Data;

/**
 * Ступень цены по площади результата: изображение площадью не больше указанной
 * стоит указанную цену. Так провайдер тарифицирует модели, у которых крупный
 * результат дороже мелкого.
 */
final class ImagePriceTierData extends Data
{
    /**
     * @param  int  $maxPixels  наибольшая площадь изображения для этой ступени
     * @param  int  $price  цена за изображение в тысячных долях копейки
     */
    public function __construct(
        public int $maxPixels,
        public int $price,
    ) {}

    /**
     * Подходит ли ступень изображению такой площади.
     */
    public function covers(int $pixels): bool
    {
        return $pixels <= $this->maxPixels;
    }
}

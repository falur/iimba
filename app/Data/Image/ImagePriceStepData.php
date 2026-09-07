<?php

declare(strict_types=1);

namespace App\Data\Image;

use Spatie\LaravelData\Data;

/**
 * Ступень количества единиц по площади результата: изображение площадью
 * не больше указанной стоит указанное число единиц. Так провайдер тарифицирует
 * модели, у которых крупный результат считается за большее число единиц,
 * чем мелкий, но дробно площадь не считается.
 */
final class ImagePriceStepData extends Data
{
    /**
     * @param  int  $maxPixels  наибольшая площадь изображения для этой ступени
     * @param  int  $units  число единиц тарификации в тысячных долях единицы
     */
    public function __construct(
        public int $maxPixels,
        public int $units,
    ) {}

    /**
     * Подходит ли ступень изображению такой площади.
     */
    public function covers(int $pixels): bool
    {
        return $pixels <= $this->maxPixels;
    }
}

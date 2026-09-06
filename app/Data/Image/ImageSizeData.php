<?php

declare(strict_types=1);

namespace App\Data\Image;

use Spatie\LaravelData\Data;

/**
 * Размер изображения в пикселях. Нужен моделям с тарификацией за мегапиксель:
 * до запуска он выводится из выбранных параметров, а после — приходит
 * фактическим размером результата.
 */
final class ImageSizeData extends Data
{
    public function __construct(
        public int $width,
        public int $height,
    ) {}

    /**
     * Число пикселей изображения.
     */
    public function pixels(): int
    {
        return $this->width * $this->height;
    }
}

<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Изображение результата: адрес для скачивания и фактический размер.
 * По размеру считается фактическая стоимость моделей с тарификацией
 * за мегапиксель.
 */
final class MediaImageData extends Data
{
    public function __construct(
        public string $url,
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

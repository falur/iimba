<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Изображение результата: адрес для скачивания и размер, если провайдер его
 * вернул. Размер приходит не от каждой модели, поэтому недостающие стороны
 * восполняет вызывающий — по тем же выбранным параметрам, по которым
 * объявлялась цена.
 */
final class MediaImageData extends Data
{
    public function __construct(
        public string $url,
        public ?int $width = null,
        public ?int $height = null,
    ) {}
}

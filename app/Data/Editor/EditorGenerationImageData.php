<?php

declare(strict_types=1);

namespace App\Data\Editor;

use Spatie\LaravelData\Data;

/**
 * Изображение генерации для холста: адрес файла и его стороны. Нулевые стороны
 * означают, что размер придётся прочитать из самого файла.
 */
final class EditorGenerationImageData extends Data
{
    public function __construct(
        public string $url,
        public int $width,
        public int $height,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Spatie\LaravelData\Data;

/**
 * Изображение генерации для холста редактора: постоянный адрес файла
 * и его стороны. Стороны записывает завершение генерации, прочитав настоящий
 * файл результата; у генераций, завершённых до появления этих свойств, сторон
 * нет, и редактор берёт их из самого загруженного изображения.
 */
final class ImageGenerationImageData extends Data
{
    public function __construct(
        public string $url,
        public ?int $width,
        public ?int $height,
    ) {}
}

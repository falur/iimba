<?php

declare(strict_types=1);

namespace App\Data\Editor;

use Spatie\LaravelData\Data;

/**
 * Изображение, с которого редактор начинает работу: адрес файла в объектном
 * хранилище и его стороны. Стороны нужны, чтобы уложить изображение на холст
 * до того, как браузер его загрузит.
 */
final class EditorSourceImageData extends Data
{
    public function __construct(
        public string $url,
        public int $width,
        public int $height,
    ) {}
}

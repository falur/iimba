<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Spatie\LaravelData\Data;

/**
 * Происхождение картинки галереи, пришедшей не с устройства: адрес
 * страницы-источника и имя автора. Хранится в свойствах записи медиатеки —
 * по ним видно, откуда взялся файл.
 */
final class GalleryImageOriginData extends Data
{
    public function __construct(
        public string $pageUrl,
        public string $authorName,
    ) {}
}

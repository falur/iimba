<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * Картинка галереи пользователя для вкладки «Файл»: постоянный адрес самого
 * файла, адрес превью для сетки, стороны хранимой картинки, имя исходного
 * файла и дата загрузки. На холст встаёт адрес файла, в сетке показывается
 * превью: полноразмерная сотня файлов из объектного хранилища стоила бы
 * исходящего трафика на каждое открытие вкладки.
 */
final class GalleryImageData extends Data
{
    public function __construct(
        public int $id,
        public string $url,
        public string $previewUrl,
        public ?int $width,
        public ?int $height,
        public string $fileName,
        public ?CarbonImmutable $createdAt,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Страница галереи пользователя. Постраничность курсорная: галерея растёт
 * сверху загруженными картинками, и номер страницы сдвигал бы уже показанное.
 * Пустой курсор следующей страницы означает конец списка. Счётчик занятых
 * мест и предел приходят с каждой страницей: вкладка показывает их рядом
 * с кнопкой загрузки.
 */
final class GalleryImagePageData extends Data
{
    /**
     * @param  array<int, GalleryImageData>  $images  картинки галереи, свежие сверху
     */
    public function __construct(
        #[DataCollectionOf(GalleryImageData::class)]
        public array $images,
        public ?string $nextCursor,
        public int $usedCount,
        public int $limit,
    ) {}
}

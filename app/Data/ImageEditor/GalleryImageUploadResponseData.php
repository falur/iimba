<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Spatie\LaravelData\Data;

/**
 * Итог загрузки картинки в галерею: принятая загрузка с самой картинкой либо
 * отказ по исчерпанному пределу с готовой формулировкой причины. Отказ —
 * ответ контура, а не ошибка запроса, поэтому приходит он успешным ответом
 * с признаком, как и отказ запуска генерации.
 */
final class GalleryImageUploadResponseData extends Data
{
    public function __construct(
        public bool $isUploaded,
        public ?GalleryImageData $image,
        public ?string $refusalMessage,
        public int $usedCount,
        public int $limit,
    ) {}
}

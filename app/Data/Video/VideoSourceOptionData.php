<?php

declare(strict_types=1);

namespace App\Data\Video;

use Spatie\LaravelData\Data;

/**
 * Готовый результат собственной генерации, годный источником текущего режима:
 * изображение для оживления, ролик для изменения. Показывается в форме,
 * чтобы взять файл из истории, а не загружать его заново.
 */
final class VideoSourceOptionData extends Data
{
    /**
     * @param  int  $generationId  генерация, результат которой берётся источником
     * @param  string  $url  постоянная ссылка на файл результата
     * @param  bool  $isVideo  ролик это или изображение: превью показывается по-разному
     */
    public function __construct(
        public int $generationId,
        public string $url,
        public bool $isVideo,
        public string $label,
    ) {}
}

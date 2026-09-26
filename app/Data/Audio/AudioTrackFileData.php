<?php

declare(strict_types=1);

namespace App\Data\Audio;

use Spatie\LaravelData\Data;

/**
 * Скачанная дорожка разделённой записи: временный файл и имя, которым назвал
 * её провайдер. Пара живёт ровно до прикрепления дорожек к генерации —
 * прикреплять их по одной нельзя, пока не скачаны все: сорвавшееся
 * скачивание оставило бы генерацию с половиной дорожек.
 */
final class AudioTrackFileData extends Data
{
    /**
     * @param  string  $path  путь скачанного временного файла
     * @param  string  $name  имя дорожки у провайдера
     */
    public function __construct(
        public string $path,
        public string $name,
    ) {}
}

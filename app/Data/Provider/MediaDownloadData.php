<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\MediaFailureReason;
use Spatie\LaravelData\Data;

/**
 * Итог скачивания файла результата: путь к скачанному временному файлу либо
 * причина отказа. Содержимое наружу не отдаётся — файл результата бывает
 * в десятки мегабайт, и держать его в памяти воркера незачем. Убрать
 * временный файл обязан вызывающий.
 */
final class MediaDownloadData extends Data
{
    public function __construct(
        public bool $isDownloaded,
        public ?string $path = null,
        public ?MediaFailureReason $failureReason = null,
    ) {}

    public static function downloaded(string $path): self
    {
        return new self(isDownloaded: true, path: $path);
    }

    public static function failed(MediaFailureReason $reason): self
    {
        return new self(isDownloaded: false, path: null, failureReason: $reason);
    }
}

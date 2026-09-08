<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\MediaFailureReason;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Итог получения результата запроса: файлы результата либо причина отказа.
 * У изображений файлов бывает несколько, у видео — один; пустой список
 * в обоих случаях тоже отказ: платить не за что.
 */
final class MediaResultData extends Data
{
    /**
     * @param  array<int, MediaFileData>  $files  файлы результата
     */
    public function __construct(
        public bool $isCompleted,
        #[DataCollectionOf(MediaFileData::class)]
        public array $files = [],
        public ?MediaFailureReason $failureReason = null,
    ) {}

    /**
     * @param  array<int, MediaFileData>  $files
     */
    public static function completed(array $files): self
    {
        return new self(isCompleted: true, files: $files);
    }

    public static function failed(MediaFailureReason $reason): self
    {
        return new self(isCompleted: false, files: [], failureReason: $reason);
    }
}

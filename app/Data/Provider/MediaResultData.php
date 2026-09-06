<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\MediaFailureReason;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Итог получения результата запроса: изображения с их размерами
 * либо причина отказа. Пустой список изображений — тоже отказ:
 * платить не за что.
 */
final class MediaResultData extends Data
{
    /**
     * @param  array<int, MediaImageData>  $images  изображения результата
     */
    public function __construct(
        public bool $isCompleted,
        #[DataCollectionOf(MediaImageData::class)]
        public array $images = [],
        public ?MediaFailureReason $failureReason = null,
    ) {}

    /**
     * @param  array<int, MediaImageData>  $images
     */
    public static function completed(array $images): self
    {
        return new self(isCompleted: true, images: $images);
    }

    public static function failed(MediaFailureReason $reason): self
    {
        return new self(isCompleted: false, images: [], failureReason: $reason);
    }
}

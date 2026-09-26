<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\MediaFailureReason;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Итог получения результата запроса: файлы результата, текст результата либо
 * причина отказа. У изображений файлов бывает несколько, у видео и аудио —
 * один, а у расшифровки речи файла нет вовсе и результат приходит текстом.
 * Пустой результат — и без файлов, и без текста — тоже отказ: платить
 * не за что.
 */
final class MediaResultData extends Data
{
    /**
     * @param  array<int, MediaFileData>  $files  файлы результата
     * @param  string|null  $text  текст результата, если провайдер ответил им
     */
    public function __construct(
        public bool $isCompleted,
        #[DataCollectionOf(MediaFileData::class)]
        public array $files = [],
        public ?string $text = null,
        public ?MediaFailureReason $failureReason = null,
    ) {}

    /**
     * @param  array<int, MediaFileData>  $files
     */
    public static function completed(array $files): self
    {
        return new self(isCompleted: true, files: $files);
    }

    /**
     * Результат, пришедший текстом: файлов у него нет.
     */
    public static function completedWithText(string $text): self
    {
        return new self(isCompleted: true, text: $text);
    }

    public static function failed(MediaFailureReason $reason): self
    {
        return new self(isCompleted: false, files: [], failureReason: $reason);
    }
}

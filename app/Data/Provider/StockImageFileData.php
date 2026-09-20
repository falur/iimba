<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\StockImageFailureReason;
use Spatie\LaravelData\Data;

/**
 * Готовая к сохранению картинка стока: путь к скачанному временному файлу,
 * его имя, адрес страницы-источника и имя автора — по ним потом видно
 * происхождение записи галереи. Содержимое наружу не отдаётся: файл кладут
 * в хранилище прямо с диска, а убрать временный файл обязан вызывающий.
 */
final class StockImageFileData extends Data
{
    public function __construct(
        public bool $isDownloaded,
        public ?string $path = null,
        public ?string $fileName = null,
        public ?string $pageUrl = null,
        public ?string $authorName = null,
        public ?StockImageFailureReason $failureReason = null,
    ) {}

    public static function downloaded(string $path, string $fileName, string $pageUrl, string $authorName): self
    {
        return new self(
            isDownloaded: true,
            path: $path,
            fileName: $fileName,
            pageUrl: $pageUrl,
            authorName: $authorName,
        );
    }

    public static function failed(StockImageFailureReason $reason): self
    {
        return new self(isDownloaded: false, failureReason: $reason);
    }
}

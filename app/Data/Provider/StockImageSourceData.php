<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Описание одной картинки стока, полученное по её идентификатору: адрес файла,
 * по которому её скачивает сам провайдер, адрес страницы-источника и имя
 * автора. За границу интеграции не выходит — адрес файла наружу не отдаётся.
 */
final class StockImageSourceData extends Data
{
    public function __construct(
        public string $fileUrl,
        public string $pageUrl,
        public string $authorName,
    ) {}
}

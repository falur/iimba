<?php

declare(strict_types=1);

namespace App\Data\Article;

use Spatie\LaravelData\Data;

/**
 * Итог приёма картинки: временный адрес, который клиент вставляет в разметку.
 * Постоянным он станет при сохранении записки.
 */
final class ArticleImageUploadedData extends Data
{
    public function __construct(public string $url) {}
}

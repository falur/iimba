<?php

declare(strict_types=1);

namespace App\Data\Article;

use Spatie\LaravelData\Data;

/**
 * Итог сохранения записки: номер, адрес и публичная ссылка. По ссылке владелец
 * сразу открывает то, что получилось.
 */
final class ArticleSavedData extends Data
{
    public function __construct(
        public int $id,
        public string $slug,
        public string $url,
    ) {}
}

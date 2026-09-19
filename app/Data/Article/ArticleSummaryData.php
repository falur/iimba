<?php

declare(strict_types=1);

namespace App\Data\Article;

use App\Enums\ArticleState;
use Spatie\LaravelData\Data;

/**
 * Строка перечня записок: то, по чему клиент выбирает, какую записку читать.
 */
final class ArticleSummaryData extends Data
{
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public ArticleState $state,
        public ?string $publishedAt,
        public string $createdAt,
        public string $updatedAt,
    ) {}
}

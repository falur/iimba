<?php

declare(strict_types=1);

namespace App\Data\Article;

use App\Enums\ArticleState;
use Spatie\LaravelData\Data;

/**
 * Записка целиком: то, что клиент читает перед правкой.
 */
final class ArticleDetailsData extends Data
{
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public string $previewText,
        public string $body,
        public ArticleState $state,
        public ?string $publishedAt,
        public string $createdAt,
        public string $updatedAt,
        public ?string $previewImageUrl,
        public string $url,
        public ?string $seoTitle,
        public ?string $seoDescription,
        public ?string $seoKeywords,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Data\Article;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Страница перечня записок вместе с её местом в перечне: без номера последней
 * страницы клиенту неоткуда узнать, что перебор закончен.
 */
final class ArticleListData extends Data
{
    /**
     * @param  array<int, ArticleSummaryData>  $articles
     */
    public function __construct(
        #[DataCollectionOf(ArticleSummaryData::class)]
        public array $articles,
        public int $page,
        public int $lastPage,
        public int $total,
    ) {}
}

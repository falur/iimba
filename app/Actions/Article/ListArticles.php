<?php

declare(strict_types=1);

namespace App\Actions\Article;

use App\Data\Article\ArticleListData;
use App\Data\Article\ArticleListRequestData;
use App\Enums\ArticleState;
use App\Models\Article;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Перечень записок для владельца: и черновики, и опубликованные. Отбор
 * по состоянию и страница приходят от вызывающего.
 */
final class ListArticles
{
    use AsAction;

    /** Сколько записок отдаётся на одной странице перечня. */
    public const int PER_PAGE = 12;

    public function __construct(private readonly DescribeArticle $describeArticle) {}

    public function handle(ArticleListRequestData $request): ArticleListData
    {
        $query = Article::query()
            ->with('media')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($request->state === ArticleState::Published) {
            $query->whereNotNull('published_at');
        }

        if ($request->state === ArticleState::Draft) {
            $query->whereNull('published_at');
        }

        $page = $query->paginate(perPage: self::PER_PAGE, page: $request->page);

        $articles = [];

        foreach ($page->items() as $article) {
            $articles[] = $this->describeArticle->summary($article);
        }

        return new ArticleListData(
            articles: $articles,
            page: $page->currentPage(),
            lastPage: $page->lastPage(),
            total: $page->total(),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Article;

use App\Data\Article\ArticleDetailsData;
use App\Data\Article\ArticleSavedData;
use App\Data\Article\ArticleSummaryData;
use App\Enums\ArticleState;
use App\Models\Article;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Записка наружу: состояние словом, даты строками и публичная ссылка. Eloquent
 * за границу слоя не уходит, поэтому перевод записи в Data-объект живёт
 * в одном месте — им пользуются все инструменты MCP.
 */
final class DescribeArticle
{
    use AsAction;

    /**
     * Записка целиком.
     */
    public function handle(Article $article): ArticleDetailsData
    {
        return new ArticleDetailsData(
            id: $article->id,
            title: $article->title,
            slug: $article->slug,
            previewText: $article->preview_text,
            body: $article->body,
            state: $this->state($article),
            publishedAt: $article->published_at?->toIso8601String(),
            createdAt: (string) $article->created_at?->toIso8601String(),
            updatedAt: (string) $article->updated_at?->toIso8601String(),
            previewImageUrl: $article->previewImage()?->getUrl(),
            url: $this->url($article),
            seoTitle: $article->seo_title,
            seoDescription: $article->seo_description,
            seoKeywords: $article->seo_keywords,
        );
    }

    /**
     * Строка перечня.
     */
    public function summary(Article $article): ArticleSummaryData
    {
        return new ArticleSummaryData(
            id: $article->id,
            title: $article->title,
            slug: $article->slug,
            state: $this->state($article),
            publishedAt: $article->published_at?->toIso8601String(),
            createdAt: (string) $article->created_at?->toIso8601String(),
            updatedAt: (string) $article->updated_at?->toIso8601String(),
        );
    }

    /**
     * Итог сохранения: номер, адрес и публичная ссылка.
     */
    public function saved(Article $article): ArticleSavedData
    {
        return new ArticleSavedData(
            id: $article->id,
            slug: $article->slug,
            url: $this->url($article),
        );
    }

    /**
     * Публичная ссылка на записку. У черновика адрес тот же, но откроется он
     * только после публикации.
     */
    private function url(Article $article): string
    {
        return route(name: 'articles.show', parameters: $article);
    }

    private function state(Article $article): ArticleState
    {
        return $article->isPublished() ? ArticleState::Published : ArticleState::Draft;
    }
}

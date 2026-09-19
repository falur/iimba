<?php

declare(strict_types=1);

namespace App\Actions\Article;

use App\Data\Article\ArticleReferenceData;
use App\Models\Article;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Записка по номеру или адресу. Клиент называет то, что у него под рукой,
 * поэтому разбор ссылки живёт в одном месте.
 */
final class FindArticle
{
    use AsAction;

    /**
     * @throws ArticleNotFoundException записки нет или ссылка пуста
     */
    public function handle(ArticleReferenceData $reference): Article
    {
        if ($reference->id === null && ($reference->slug === null || $reference->slug === '')) {
            throw ArticleNotFoundException::withoutReference();
        }

        $query = Article::query();

        if ($reference->id !== null) {
            $query->whereKey($reference->id);
        } else {
            $query->where(column: 'slug', operator: '=', value: $reference->slug);
        }

        $article = $query->first();

        if (! $article instanceof Article) {
            throw ArticleNotFoundException::make();
        }

        return $article;
    }
}

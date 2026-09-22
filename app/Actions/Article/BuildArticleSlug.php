<?php

declare(strict_types=1);

namespace App\Actions\Article;

use App\Models\Article;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Адрес записки. Правило адреса живёт в одном месте: им пользуются
 * и административная часть, где адрес подставляется из заголовка,
 * и инструменты MCP, где записка приходит без адреса вовсе.
 */
final class BuildArticleSlug
{
    use AsAction;

    /**
     * Транслитерация источника в латиницу: «Моя записка» даёт `moya-zapiska`.
     * Заголовок без транслитерируемых знаков даёт пустую строку — уникальный
     * адрес из неё собирает `uniqueFor()`.
     */
    public function handle(string $source): string
    {
        return Str::slug(title: $source, separator: '-', language: 'ru');
    }

    /**
     * Уникальный адрес этой записки. Занятый другой запиской и пустой адрес
     * получает номер записки: он уникален, поэтому повторного столкновения
     * не будет.
     */
    public function uniqueFor(string $source, Article $article): string
    {
        $slug = $this->handle($source);

        if ($slug !== '' && ! $this->isTaken(slug: $slug, article: $article)) {
            return $slug;
        }

        return $slug === '' ? (string) $article->id : $slug.'-'.$article->id;
    }

    /**
     * Занят ли адрес другой запиской.
     */
    private function isTaken(string $slug, Article $article): bool
    {
        return Article::query()
            ->where(column: 'slug', operator: '=', value: $slug)
            ->whereKeyNot($article->getKey())
            ->exists();
    }
}

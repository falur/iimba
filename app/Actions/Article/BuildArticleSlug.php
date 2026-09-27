<?php

declare(strict_types=1);

namespace App\Actions\Article;

use App\Models\Article;
use Illuminate\Database\ConnectionInterface;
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

    public function __construct(private readonly ConnectionInterface $connection) {}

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
     * Уникальный адрес этой записки среди текущих и прежних адресов.
     * Вызывается только внутри транзакции с общей блокировкой адресов.
     */
    public function uniqueFor(string $source, Article $article): string
    {
        $slug = $this->handle($source);

        if ($slug === '') {
            $slug = (string) $article->id;
        }

        if (! $this->isTaken(slug: $slug, article: $article)) {
            return $slug;
        }

        $suffix = '-'.$article->id;
        $base = mb_substr(string: $slug, start: 0, length: 255 - strlen($suffix));
        $candidate = $base.$suffix;
        $number = 2;

        while ($this->isTaken(slug: $candidate, article: $article)) {
            $numberSuffix = $suffix.'-'.$number;
            $candidate = mb_substr(string: $slug, start: 0, length: 255 - strlen($numberSuffix)).$numberSuffix;
            $number++;
        }

        return $candidate;
    }

    /**
     * Занят ли адрес другой запиской.
     */
    private function isTaken(string $slug, Article $article): bool
    {
        $current = Article::query()
            ->where(column: 'slug', operator: '=', value: $slug)
            ->whereKeyNot($article->getKey())
            ->exists();

        return $current || $this->connection->table('article_slug_redirects')
            ->where(column: 'slug', operator: '=', value: $slug)
            ->where(column: 'article_id', operator: '!=', value: $article->getKey())
            ->exists();
    }
}

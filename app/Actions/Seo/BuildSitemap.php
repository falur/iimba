<?php

declare(strict_types=1);

namespace App\Actions\Seo;

use Illuminate\Database\ConnectionInterface;

final class BuildSitemap
{
    public function __construct(private readonly ConnectionInterface $connection) {}

    public function index(): string
    {
        $articles = $this->connection->table('articles')
            ->whereNotNull('published_at')
            ->orderBy('id')
            ->get(['slug', 'updated_at']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        $urls = [
            route('home'),
            route('tools.index'),
            route(name: 'tools.show', parameters: ['kind' => 'chat']),
            route(name: 'tools.show', parameters: ['kind' => 'images']),
            route(name: 'tools.show', parameters: ['kind' => 'video']),
            route(name: 'tools.show', parameters: ['kind' => 'audio']),
            route(name: 'tools.show', parameters: ['kind' => 'image-editor']),
            route('contacts'),
            route('legal.personal-data'),
            route('legal.terms'),
        ];

        if ($articles->isNotEmpty()) {
            $urls[] = route('articles.index');
        }

        foreach ($urls as $url) {
            $xml .= '<url><loc>'.$this->escape($url).'</loc></url>';
        }

        foreach ($articles as $article) {
            $updatedAt = $article->updated_at;
            $xml .= '<url><loc>'.$this->escape(route(name: 'articles.show', parameters: ['article' => $article->slug])).'</loc>';

            if (is_string($updatedAt)) {
                $xml .= '<lastmod>'.substr(string: $updatedAt, offset: 0, length: 10).'</lastmod>';
            }

            $xml .= '</url>';
        }

        return $xml.'</urlset>';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars(string: $value, flags: ENT_XML1 | ENT_QUOTES, encoding: 'UTF-8');
    }
}

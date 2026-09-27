<?php

declare(strict_types=1);

namespace App\Actions\Seo;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Config;

final class BuildSitemap
{
    public const int ARTICLES_PER_PART = 1000;

    public function __construct(private readonly ConnectionInterface $connection) {}

    public function index(): string
    {
        $xml = $this->start('sitemapindex');
        $xml .= '<sitemap><loc>'.$this->escape($this->url('/sitemaps/pages.xml')).'</loc></sitemap>';

        $count = $this->publishedCount();
        $parts = (int) ceil($count / self::ARTICLES_PER_PART);

        for ($page = 1; $page <= $parts; $page++) {
            $xml .= '<sitemap><loc>'.$this->escape($this->url('/sitemaps/articles/'.$page.'.xml')).'</loc></sitemap>';
        }

        return $xml.'</sitemapindex>';
    }

    public function pages(): string
    {
        $xml = $this->start('urlset');
        $paths = [
            '/', '/tools', '/tools/chat', '/tools/images', '/tools/video', '/tools/audio',
            '/tools/image-editor', '/contacts', '/legal/personal-data', '/legal/terms',
        ];

        if ($this->publishedCount() > 0) {
            $paths[] = '/articles';
        }

        foreach ($paths as $path) {
            $xml .= '<url><loc>'.$this->escape($this->url($path)).'</loc></url>';
        }

        return $xml.'</urlset>';
    }

    public function articles(int $part): ?string
    {
        $count = $this->publishedCount();

        if ($part < 1 || ($part - 1) * self::ARTICLES_PER_PART >= $count) {
            return null;
        }

        $articles = $this->connection->table('articles')
            ->whereNotNull('published_at')
            ->orderBy('id')
            ->offset(($part - 1) * self::ARTICLES_PER_PART)
            ->limit(self::ARTICLES_PER_PART)
            ->get(['slug', 'updated_at']);

        $xml = $this->start('urlset');

        foreach ($articles as $article) {
            $slug = $article->slug;
            $updatedAt = $article->updated_at;
            $xml .= '<url><loc>'.$this->escape($this->url('/articles/'.rawurlencode(is_string($slug) ? $slug : ''))).'</loc>';

            if (is_string($updatedAt)) {
                $xml .= '<lastmod>'.substr(string: $updatedAt, offset: 0, length: 10).'</lastmod>';
            }

            $xml .= '</url>';
        }

        return $xml.'</urlset>';
    }

    private function publishedCount(): int
    {
        return $this->connection->table('articles')->whereNotNull('published_at')->count();
    }

    private function start(string $root): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<'.$root.' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    }

    private function url(string $path): string
    {
        return rtrim(string: Config::string('app.url'), characters: '/').$path;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars(string: $value, flags: ENT_XML1 | ENT_QUOTES, encoding: 'UTF-8');
    }
}

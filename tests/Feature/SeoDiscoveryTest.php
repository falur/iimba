<?php

declare(strict_types=1);

use App\Actions\Seo\BuildSitemap;
use App\Models\Article;

function enableSeoDiscovery(): string
{
    $origin = 'https://xn--80abuau.xn--p1ai';
    config()->set('app.env', 'production');
    config()->set('app.url', $origin);
    config()->set('seo.indexing_enabled', true);

    return $origin;
}

test('robots доступен без сессии, а карты закрыты до включения индексации', function (): void {
    $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertHeaderMissing('Set-Cookie')
        ->assertSee('Allow: /')
        ->assertDontSee('Sitemap:');

    $this->get('/sitemap.xml')->assertNotFound();
    $this->get('/sitemaps/pages.xml')->assertNotFound();
});

test('robots и карты открываются только на основном рабочем адресе', function (): void {
    $origin = enableSeoDiscovery();

    $this->get($origin.'/robots.txt')
        ->assertOk()
        ->assertHeaderMissing('Set-Cookie')
        ->assertSee('Sitemap: '.$origin.'/sitemap.xml');

    $this->get($origin.'/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertHeaderMissing('Set-Cookie')
        ->assertSee($origin.'/sitemaps/pages.xml');

    $this->get('https://other.example/sitemap.xml')->assertNotFound();
});

test('карта страниц показывает непустой раздел и только опубликованные материалы', function (): void {
    $origin = enableSeoDiscovery();
    $empty = $this->get($origin.'/sitemaps/pages.xml')->assertOk();

    expect((string) $empty->getContent())->not->toContain('<loc>'.$origin.'/articles</loc>');

    $this->get($origin.'/articles')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex');

    Article::factory()->draft()->create();
    $this->get($origin.'/sitemaps/pages.xml')->assertDontSee('<loc>'.$origin.'/articles</loc>', escape: false);

    $published = Article::factory()->create(['slug' => 'published-note']);
    $pages = (string) $this->get($origin.'/sitemaps/pages.xml')->assertOk()->getContent();
    $articles = (string) $this->get($origin.'/sitemaps/articles/1.xml')->assertOk()->getContent();

    expect($pages)->toContain('<loc>'.$origin.'/articles</loc>')
        ->toContain('<loc>'.$origin.'/tools</loc>')
        ->toContain('<loc>'.$origin.'/tools/image-editor</loc>')
        ->and($articles)->toContain('<loc>'.$origin.'/articles/'.$published->slug.'</loc>')
        ->not->toContain('/articles/'.$published->slug.'?');

    $xml = new DOMDocument;
    expect($xml->loadXML($pages))->toBeTrue();
    expect($xml->loadXML($articles))->toBeTrue();

    $published->update(['published_at' => null]);
    $this->get($origin.'/sitemaps/articles/1.xml')->assertNotFound();
});

test('карта разделяет 1001 публикацию на две непустые части', function (): void {
    $origin = enableSeoDiscovery();
    Article::factory()->count(BuildSitemap::ARTICLES_PER_PART + 1)->create();

    $index = (string) $this->get($origin.'/sitemap.xml')->assertOk()->getContent();
    $first = (string) $this->get($origin.'/sitemaps/articles/1.xml')->assertOk()->getContent();
    $second = (string) $this->get($origin.'/sitemaps/articles/2.xml')->assertOk()->getContent();

    expect($index)
        ->toContain('/sitemaps/articles/1.xml')
        ->toContain('/sitemaps/articles/2.xml')
        ->not->toContain('/sitemaps/articles/3.xml');
    expect(substr_count($first, '<url>'))->toBe(BuildSitemap::ARTICLES_PER_PART);
    expect(substr_count($second, '<url>'))->toBe(1);

    $this->get($origin.'/sitemaps/articles/3.xml')->assertNotFound();
    $this->get($origin.'/sitemaps/articles/0.xml')->assertNotFound();
    $this->get($origin.'/sitemaps/articles/01.xml')->assertNotFound();
});

test('HEAD сохраняет тип и статус без тела', function (): void {
    $origin = enableSeoDiscovery();

    $this->head($origin.'/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    $this->head($origin.'/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
});

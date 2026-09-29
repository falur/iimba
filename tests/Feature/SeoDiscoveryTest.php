<?php

declare(strict_types=1);

use App\Models\Article;

function configureSeoOrigin(): string
{
    $origin = 'https://xn--80abuau.xn--p1ai';
    config()->set('app.url', $origin);

    return $origin;
}

test('robots и карты доступны без сессии в любом окружении', function (): void {
    $origin = rtrim(config()->string('app.url'), '/');

    $this->get($origin.'/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertHeaderMissing('Set-Cookie')
        ->assertSee('Allow: /')
        ->assertSee('Sitemap: '.$origin.'/sitemap.xml');

    $this->get($origin.'/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('<urlset', escape: false);
});

test('robots и карта используют URL текущего запроса', function (): void {
    $origin = configureSeoOrigin();

    $this->get($origin.'/robots.txt')
        ->assertOk()
        ->assertHeaderMissing('Set-Cookie')
        ->assertSee('Sitemap: '.$origin.'/sitemap.xml');

    $this->get($origin.'/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertHeaderMissing('Set-Cookie')
        ->assertSee('<loc>'.$origin.'/tools</loc>', escape: false)
        ->assertDontSee('<sitemapindex', escape: false);

    $this->get('https://other.example/sitemap.xml')
        ->assertOk()
        ->assertSee('<loc>https://other.example/tools</loc>', escape: false);
});

test('карта страниц показывает непустой раздел и только опубликованные материалы', function (): void {
    $origin = configureSeoOrigin();
    $empty = $this->get($origin.'/sitemap.xml')->assertOk();

    expect((string) $empty->getContent())->not->toContain('<loc>'.$origin.'/articles</loc>');

    $this->get($origin.'/articles')
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex,follow">', escape: false);

    Article::factory()->draft()->create();
    $this->get($origin.'/sitemap.xml')->assertDontSee('<loc>'.$origin.'/articles</loc>', escape: false);

    $published = Article::factory()->create(['slug' => 'published-note']);
    $sitemap = (string) $this->get($origin.'/sitemap.xml')->assertOk()->getContent();

    expect($sitemap)->toContain('<loc>'.$origin.'/articles</loc>')
        ->toContain('<loc>'.$origin.'/tools</loc>')
        ->toContain('<loc>'.$origin.'/tools/image-editor</loc>')
        ->toContain('<loc>'.$origin.'/articles/'.$published->slug.'</loc>')
        ->not->toContain('/articles/'.$published->slug.'?');

    $xml = new DOMDocument;
    expect($xml->loadXML($sitemap))->toBeTrue();

    $published->update(['published_at' => null]);
    $this->get($origin.'/sitemap.xml')
        ->assertDontSee('<loc>'.$origin.'/articles</loc>', escape: false)
        ->assertDontSee('<loc>'.$origin.'/articles/'.$published->slug.'</loc>', escape: false);
});

test('все опубликованные записки находятся в одной карте', function (): void {
    $origin = configureSeoOrigin();
    $first = Article::factory()->create(['slug' => 'first-note']);
    $second = Article::factory()->create(['slug' => 'second-note']);

    $sitemap = (string) $this->get($origin.'/sitemap.xml')->assertOk()->getContent();

    expect($sitemap)
        ->toContain('<loc>'.$origin.'/articles/'.$first->slug.'</loc>')
        ->toContain('<loc>'.$origin.'/articles/'.$second->slug.'</loc>')
        ->not->toContain('/sitemaps/');

    $this->get($origin.'/sitemaps/pages.xml')->assertNotFound();
    $this->get($origin.'/sitemaps/articles/1.xml')->assertNotFound();
});

test('HEAD сохраняет тип и статус без тела', function (): void {
    $origin = configureSeoOrigin();

    $this->head($origin.'/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    $this->head($origin.'/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
});

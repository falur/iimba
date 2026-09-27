<?php

declare(strict_types=1);

use App\Actions\Article\SaveArticle;
use App\Data\Article\ArticleData;
use App\Models\Article;
use App\Models\User;
use App\Support\ArticleAttachments;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

test('публичная страница получает полный SEO-набор без дублей', function (): void {
    config()->set('app.env', 'production');
    config()->set('app.url', 'https://xn--80abuau.xn--p1ai');
    config()->set('seo.indexing_enabled', true);

    $response = $this->get('https://xn--80abuau.xn--p1ai/');

    $response->assertOk();
    $html = (string) $response->getContent();

    expect($html)
        ->toContain('lang="ru"')
        ->toContain('<meta name="robots" content="index,follow">')
        ->toContain('<link rel="canonical" href="https://xn--80abuau.xn--p1ai/">')
        ->toContain('<meta property="og:image:width" content="1200">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">')
        ->toContain('"@type":"WebSite"');

    expect(substr_count($html, '<title>'))->toBe(1);
    expect(substr_count($html, 'name="description"'))->toBe(1);
    expect(substr_count($html, 'rel="canonical"'))->toBe(1);
});

test('выключенная индексация закрывает страницу при сохранении основного адреса', function (): void {
    config()->set('seo.indexing_enabled', false);

    $response = $this->withServerVariables(['HTTP_HOST' => 'untrusted.example'])->get('/?utm_source=test');

    $response->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    expect((string) $response->getContent())
        ->toContain('<meta name="robots" content="noindex,follow">')
        ->toContain('rel="canonical" href="'.config('app.url').'/"')
        ->not->toContain('untrusted.example');
});

test('рабочий домен устраняет зеркало одним редиректом и отказывает чужому host', function (): void {
    config()->set('app.env', 'production');
    config()->set('app.url', 'https://xn--80abuau.xn--p1ai');

    $this->get('https://www.xn--80abuau.xn--p1ai/contacts?utm_source=test')
        ->assertStatus(301)
        ->assertRedirect('https://xn--80abuau.xn--p1ai/contacts?utm_source=test');

    $this->get('https://unknown.example/')
        ->assertNotFound()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertDontSee('Мультимедиа-студия', escape: false);
});

test('production healthcheck доступен по HTTP без проверки домена и редиректа', function (string $origin): void {
    config()->set('app.env', 'production');
    config()->set('app.url', 'https://xn--80abuau.xn--p1ai');

    $this->get($origin.'/up')
        ->assertOk()
        ->assertHeaderMissing('Location')
        ->assertSee('Application up')
        ->assertDontSee('rel="canonical"', escape: false);
})->with(['http://127.0.0.1', 'http://localhost', 'http://xn--80abuau.xn--p1ai']);

test('публичный завершающий слеш устраняется без цепочки редиректов и не затрагивает POST', function (): void {
    config()->set('app.env', 'production');
    config()->set('app.url', 'https://xn--80abuau.xn--p1ai');

    $this->get('http://www.xn--80abuau.xn--p1ai/tools/chat/?utm_source=test')
        ->assertStatus(301)
        ->assertRedirect('https://xn--80abuau.xn--p1ai/tools/chat?utm_source=test');

    $this->get('http://www.xn--80abuau.xn--p1ai/tools/?utm_source=test')
        ->assertStatus(301)
        ->assertRedirect('https://xn--80abuau.xn--p1ai/tools?utm_source=test');

    $this->get('https://xn--80abuau.xn--p1ai/contacts/?utm_source=test')
        ->assertStatus(301)
        ->assertRedirect('https://xn--80abuau.xn--p1ai/contacts?utm_source=test');

    $this->get('https://xn--80abuau.xn--p1ai/tools/unknown/')->assertNotFound();
    $this->post('https://xn--80abuau.xn--p1ai/contacts/?check=1')->assertStatus(405);
});

test('HEAD публичной страницы нормализует завершающий слеш', function (): void {
    config()->set('app.env', 'production');
    config()->set('app.url', 'https://xn--80abuau.xn--p1ai');

    $this->head('https://xn--80abuau.xn--p1ai/contacts/?check=1')
        ->assertStatus(301)
        ->assertRedirect('https://xn--80abuau.xn--p1ai/contacts?check=1');
});

test('за доверенным фронтом HTTPS определяется по заголовку прокси', function (): void {
    config()->set('app.env', 'production');
    config()->set('app.url', 'https://xn--80abuau.xn--p1ai');
    config()->set('trustedproxy.proxies', '10.20.0.1');

    $this->withServerVariables([
        'REMOTE_ADDR' => '10.20.0.1',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_HOST' => 'other.example',
    ])->get('http://xn--80abuau.xn--p1ai/contacts')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="https://xn--80abuau.xn--p1ai/contacts">', escape: false);
});

test('закрытая страница не выводит личные данные в поисковые теги', function (): void {
    $this->actingAs(User::factory()->create(['name' => 'Секретное имя']))
        ->get('/app')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertDontSee('rel="canonical"', escape: false)
        ->assertSee('<meta property="og:url" content="'.config('app.url').'/">', escape: false);
});

test('ошибка и служебная страница имеют noindex и не получают canonical', function (): void {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertDontSee('rel="canonical"', escape: false);

    $this->get('/admin/login')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertSee('<meta property="og:site_name"', escape: false);
});

test('панель очередей, Telegram и offline получают служебный SEO-набор', function (): void {
    applyDeploymentData();

    $this->actingAs(administrator())->get('/horizon')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', escape: false);

    $this->get('/telegram')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    $this->get('/offline')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
});

test('сбой сохраняет статус 500 и запрет индексации', function (): void {
    Route::get(uri: '/seo-failure', action: static function (): never {
        throw new RuntimeException('Проверка статуса');
    })->name('seo.failure');

    $this->get('/seo-failure')
        ->assertStatus(500)
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertDontSee('rel="canonical"', escape: false);
});

test('DOM разных публичных страниц содержит только их собственные теги head', function (): void {
    $homeHtml = (string) $this->get('/')->assertOk()->getContent();
    $contactsHtml = (string) $this->get('/contacts')->assertOk()->getContent();

    $homeDocument = new DOMDocument;
    $contactsDocument = new DOMDocument;
    $homeDocument->loadHTML(source: $homeHtml, options: LIBXML_NOERROR | LIBXML_NOWARNING);
    $contactsDocument->loadHTML(source: $contactsHtml, options: LIBXML_NOERROR | LIBXML_NOWARNING);

    $home = new DOMXPath($homeDocument);
    $contacts = new DOMXPath($contactsDocument);

    expect($home->query('/html/head/title')->item(0)?->textContent)
        ->toBe('Мультимедиа-студия с нейросетями — ИИмба');
    expect($contacts->query('/html/head/title')->item(0)?->textContent)
        ->toBe('Контакты и реквизиты — ИИмба');
    expect($home->query('/html/head/meta[@name="description"]')->length)->toBe(1);
    expect($contacts->query('/html/head/meta[@name="description"]')->length)->toBe(1);
    expect($home->query('/html/head/link[@rel="canonical"]')->length)->toBe(1);
    expect($contacts->query('/html/head/link[@rel="canonical"]')->length)->toBe(1);
    expect($contacts->query('/html/head/meta[@property="og:title"]')->item(0)?->attributes?->getNamedItem('content')?->nodeValue)
        ->toBe('Контакты и реквизиты — ИИмба');
});

test('записка использует сохранённые SEO-поля и готовую картинку', function (): void {
    Storage::fake('s3');
    $attachments = app(ArticleAttachments::class);
    $article = app(SaveArticle::class)->handle(new ArticleData(
        title: 'Заголовок записки',
        previewText: 'Обычный предпоказ',
        body: 'Текст записки',
        isPublished: true,
        slug: null,
        previewImagePath: $attachments->store(contents: imageBytes(width: 1200, height: 630), extension: 'png'),
        seoTitle: 'SEO заголовок',
        seoDescription: 'SEO описание',
        seoKeywords: 'нейросети, статьи, нейросети',
    ));

    $preview = $article->fresh()->previewImage();
    expect($preview->hasGeneratedConversion(Article::SEO_CONVERSION))->toBeTrue();

    $response = $this->get(route('articles.show', $article))->assertOk();
    $html = (string) $response->getContent();

    expect($html)
        ->toContain('<title>SEO заголовок — '.config('app.name').'</title>')
        ->toContain('<meta name="description" content="SEO описание">')
        ->toContain('<meta name="keywords" content="нейросети, статьи">')
        ->toContain('<meta property="og:image" content="'.$preview->getUrl(Article::SEO_CONVERSION).'">')
        ->toContain('"@type":"BlogPosting"')
        ->toContain('"headline":'.json_encode('Заголовок записки'));
});

test('записка без подготовленной картинки использует общее социальное превью', function (): void {
    $article = Article::factory()->create();

    $this->get(route('articles.show', $article))
        ->assertOk()
        ->assertSee('<meta property="og:image" content="'.config('app.url').'/images/seo-preview.png">', escape: false)
        ->assertSee('"@type":"BlogPosting"', escape: false);
});

test('каждый публичный шаблон отдаёт полный непустой SEO-набор и один H1', function (string $path): void {
    $html = (string) $this->get($path)->assertOk()->getContent();
    $document = new DOMDocument;
    $document->loadHTML(source: $html, options: LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($document);

    expect($dom->query('/html[@lang="ru"]')->length)->toBe(1)
        ->and($dom->query('/html/head/title')->length)->toBe(1)
        ->and(trim($dom->query('/html/head/title')->item(0)?->textContent ?? ''))->not->toBe('')
        ->and($dom->query('/html/head/meta[@name="description" and @content!=""]')->length)->toBe(1)
        ->and($dom->query('/html/head/meta[@name="keywords" and @content!=""]')->length)->toBe(1)
        ->and($dom->query('/html/head/meta[@name="robots"]')->length)->toBe(1)
        ->and($dom->query('/html/head/meta[@property="og:title" and @content!=""]')->length)->toBe(1)
        ->and($dom->query('/html/head/meta[@property="og:description" and @content!=""]')->length)->toBe(1)
        ->and($dom->query('/html/head/meta[@property="og:image" and @content!=""]')->length)->toBe(1)
        ->and($dom->query('/html/head/meta[@name="twitter:card"]')->length)->toBe(1)
        ->and($dom->query('/html/head/link[@rel="canonical"]')->length)->toBe(1)
        ->and($dom->query('/html/body//h1')->length)->toBe(1);
})->with([
    '/', '/tools', '/tools/chat', '/tools/images', '/tools/video', '/tools/audio', '/tools/image-editor',
    '/articles', '/contacts', '/legal/personal-data', '/legal/terms',
]);

test('кавычки и разметка в данных записки не разрывают JSON-LD', function (): void {
    $title = 'Кавычки " и & </script> в названии';
    $article = Article::factory()->create([
        'title' => $title,
        'preview_text' => 'Описание & </script> для проверки',
    ]);

    $html = (string) $this->get(route('articles.show', $article))->assertOk()->getContent();
    $document = new DOMDocument;
    $document->loadHTML(source: $html, options: LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($document);
    $scripts = $dom->query('//script[@type="application/ld+json"]');
    $posting = null;

    foreach ($scripts as $script) {
        $data = json_decode($script->textContent);

        if ($data instanceof stdClass && ($data->{'@type'} ?? null) === 'BlogPosting') {
            $posting = $data;
        }
    }

    expect($posting)->not->toBeNull()
        ->and($posting->headline)->toBe($title)
        ->and($posting->description)->toBe('Описание & для проверки');
});

<?php

declare(strict_types=1);

use App\Actions\Article\SaveArticle;
use App\Data\Article\ArticleData;
use App\Models\Article;
use App\Models\Chat;
use App\Models\User;
use App\Support\ArticleAttachments;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

test('публичная страница получает полный SEO-набор без дублей', function (): void {
    config()->set('app.url', 'https://xn--80abuau.xn--p1ai');

    $response = $this->get('https://xn--80abuau.xn--p1ai/');

    $response->assertOk();
    $html = (string) $response->getContent();

    expect($html)
        ->toContain('lang="ru"')
        ->toContain('<meta name="robots" content="index,follow">')
        ->toContain('<link rel="canonical" href="https://xn--80abuau.xn--p1ai/">')
        ->toContain('<meta property="og:image:width" content="1200">')
        ->toContain('<meta property="og:image:secure_url" content="https://xn--80abuau.xn--p1ai/images/seo-preview.png">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">')
        ->toContain('"@type": "WebSite"');

    expect(substr_count($html, '<title>'))->toBe(1);
    expect(substr_count($html, 'name="description"'))->toBe(1);
    expect(substr_count($html, 'rel="canonical"'))->toBe(1);
});

test('публичная страница остаётся индексируемой при другом Host', function (): void {
    $response = $this->get('http://untrusted.example/?utm_source=test');

    $response->assertOk()->assertHeaderMissing('X-Robots-Tag');
    $html = (string) $response->getContent();
    preg_match(pattern: '/<link rel="canonical" href="([^"]+)">/', subject: $html, matches: $canonical);

    expect($html)->toContain('<meta name="robots" content="index,follow">');
    expect($canonical[1] ?? null)->toBe('http://untrusted.example/');
});

test('PHP не фильтрует Host и не перенаправляет зеркало', function (): void {
    config()->set('app.url', 'https://xn--80abuau.xn--p1ai');

    $this->get('https://www.xn--80abuau.xn--p1ai/contacts?utm_source=test')
        ->assertOk()
        ->assertHeaderMissing('X-Robots-Tag')
        ->assertHeaderMissing('Location')
        ->assertSee('<meta name="robots" content="index,follow">', escape: false);

    $this->get('https://unknown.example/')
        ->assertOk()
        ->assertHeaderMissing('X-Robots-Tag')
        ->assertHeaderMissing('Location')
        ->assertSee('<meta name="robots" content="index,follow">', escape: false)
        ->assertSee('<link rel="canonical" href="https://unknown.example/">', escape: false);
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

test('PHP отдаёт запрос со слешем фронту без собственного редиректа', function (): void {
    config()->set('app.env', 'production');
    config()->set('app.url', 'https://xn--80abuau.xn--p1ai');

    $this->get('http://www.xn--80abuau.xn--p1ai/tools/chat/?utm_source=test')
        ->assertOk()
        ->assertHeaderMissing('Location');

    $this->get('https://xn--80abuau.xn--p1ai/contacts/?utm_source=test')
        ->assertOk()
        ->assertHeaderMissing('Location');

    $this->get('https://xn--80abuau.xn--p1ai/tools/unknown/')->assertNotFound();
    $this->post('https://xn--80abuau.xn--p1ai/contacts/?check=1')->assertStatus(405);
});

test('PHP не перенаправляет HEAD публичной страницы со слешем', function (): void {
    config()->set('app.env', 'production');
    config()->set('app.url', 'https://xn--80abuau.xn--p1ai');

    $this->head('https://xn--80abuau.xn--p1ai/contacts/?check=1')
        ->assertOk()
        ->assertHeaderMissing('Location');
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
        ->assertHeaderMissing('X-Robots-Tag')
        ->assertDontSee('rel="canonical"', escape: false)
        ->assertSee('<meta name="robots" content="noindex,follow">', escape: false)
        ->assertDontSee('<meta property="og:url"', escape: false);
});

test('первый ответ отложенного списка получает один закрытый SEO-набор', function (): void {
    $response = $this->actingAs(User::factory()->create())->get(route('chats.index'));

    $response->assertOk()
        ->assertSee('Страница загружается')
        ->assertSee('<meta name="viewport" content="width=device-width, initial-scale=1">', escape: false)
        ->assertSee('<title>Кабинет — ИИмба</title>', escape: false)
        ->assertSee('<meta name="robots" content="noindex,follow">', escape: false)
        ->assertDontSee('rel="canonical"', escape: false);

    expect(substr_count(haystack: (string) $response->getContent(), needle: '<title>'))->toBe(1);
});

test('первый ответ отложенного детального маршрута получает закрытый SEO-набор без данных чата', function (): void {
    $user = User::factory()->create();
    $chat = Chat::factory()->for($user)->manuallyTitled('Личная беседа')->create();

    $response = $this->actingAs($user)->get(route(name: 'chats.show', parameters: ['chat' => $chat->getKey()]));

    $response->assertOk()
        ->assertSee('Страница загружается')
        ->assertSee('<meta name="viewport" content="width=device-width, initial-scale=1">', escape: false)
        ->assertSee('<title>Кабинет — ИИмба</title>', escape: false)
        ->assertSee('<meta name="robots" content="noindex,follow">', escape: false)
        ->assertDontSee('Личная беседа')
        ->assertDontSee('rel="canonical"', escape: false);

    expect(substr_count(haystack: (string) $response->getContent(), needle: '<title>'))->toBe(1);
});

test('ошибка и служебная страница имеют noindex и не получают canonical', function (): void {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('<meta name="robots" content="noindex,follow">', escape: false)
        ->assertDontSee('rel="canonical"', escape: false);

    $this->get('/admin/login')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertDontSee('<meta property="og:site_name"', escape: false);
});

test('Filament и Horizon закрыты от индексации без SEO-блока', function (): void {
    applyDeploymentData();

    $this->actingAs(administrator())->get('/horizon')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertDontSee('<meta name="twitter:card"', escape: false);
});

test('Telegram и offline явно закрыты от индексации без социальных тегов', function (): void {
    $this->get('/telegram')
        ->assertOk()
        ->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('<meta name="robots" content="noindex,follow">', escape: false)
        ->assertDontSee('<meta name="twitter:card"', escape: false);
    $this->get('/offline')
        ->assertOk()
        ->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('<meta name="robots" content="noindex,follow">', escape: false)
        ->assertDontSee('<meta name="twitter:card"', escape: false);
});

test('произвольный HTML-ответ не получает SEO-метаданные', function (): void {
    $html = '<!DOCTYPE html><html lang="en"><head><title>Свой заголовок</title><meta name="viewport" content="custom"></head><body>Тест</body></html>';
    Route::get(uri: '/seo-raw-html', action: static fn (): Response => new Response(content: $html))
        ->name('seo.raw-html');

    $this->get('/seo-raw-html')
        ->assertOk()
        ->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('<html lang="en">', escape: false)
        ->assertSee('<title>Свой заголовок</title>', escape: false)
        ->assertSee('<meta name="viewport" content="custom">', escape: false)
        ->assertDontSee('og:title', escape: false);
});

test('редактор сохраняет viewport-fit в своём Blade-шаблоне', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/app/image-editor')
        ->assertOk()
        ->assertSee('<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">', escape: false)
        ->assertSee('<meta name="robots" content="noindex,follow">', escape: false);
});

test('сбой сохраняет статус 500 и запрет индексации', function (): void {
    config()->set('app.debug', false);

    Route::get(uri: '/seo-failure', action: static function (): never {
        throw new RuntimeException('Проверка статуса');
    })->name('seo.failure');

    $this->get('/seo-failure')
        ->assertStatus(500)
        ->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('<meta name="robots" content="noindex,follow">', escape: false)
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
        ->toContain('<meta property="og:image:type" content="image/'.Article::SEO_IMAGE_FORMAT.'">')
        ->toContain('<meta property="og:image:width" content="'.Article::SEO_IMAGE_WIDTH.'">')
        ->toContain('<meta property="og:image:height" content="'.Article::SEO_IMAGE_HEIGHT.'">')
        ->toContain('"@type": "BlogPosting"')
        ->toContain('"headline": '.json_encode('Заголовок записки'));
});

test('записка без подготовленной картинки использует общее социальное превью', function (): void {
    $article = Article::factory()->create();

    $this->get(route('articles.show', $article))
        ->assertOk()
        ->assertSee('<meta property="og:image" content="'.asset('images/seo-preview.png').'">', escape: false)
        ->assertSee('<meta property="og:image:type" content="image/png">', escape: false)
        ->assertSee('"@type": "BlogPosting"', escape: false);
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

    expect($dom->query('/html/head/meta[@property="og:title"]')->item(0)?->attributes?->getNamedItem('content')?->nodeValue)
        ->toBe($title);
    expect($dom->query('/html/head/meta[@property="og:description"]')->item(0)?->attributes?->getNamedItem('content')?->nodeValue)
        ->toBe('Описание & для проверки');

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

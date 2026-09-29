<?php

declare(strict_types=1);

use App\Actions\Article\SaveArticle;
use App\Data\Article\ArticleData;
use App\Livewire\Article\Articles;
use App\Models\Article;
use App\Models\User;
use App\Support\ArticleAttachments;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');
});

/**
 * Опубликованная записка с картинкой предпоказа и картинкой в тексте —
 * такой, какой её сохраняет административная часть.
 */
function articleWithImages(string $title = 'Записка с картинками'): Article
{
    $attachments = app(ArticleAttachments::class);
    $inside = $attachments->store(contents: imageBytes(width: 900, height: 600), extension: 'png');

    return app(SaveArticle::class)->handle(new ArticleData(
        title: $title,
        previewText: 'Короткое описание',
        body: 'Текст ![Схема]('.$attachments->url($inside).') дальше',
        isPublished: true,
        slug: null,
        previewImagePath: $attachments->store(contents: imageBytes(width: 1200, height: 1200), extension: 'png'),
    ));
}

test('страница записки картинку предпоказа не показывает', function (): void {
    // Предпоказ нужен плитке раздела: на самой странице он повторял бы картинку,
    // которую автор и так поставил в текст, где счёл нужным.
    $article = articleWithImages();

    $html = (string) $this->get(route('articles.show', $article))->assertOk()->getContent();

    expect($html)->not->toContain((string) $article->previewImage()->getUrl())
        ->and($html)->toContain($article->bodyImages()->first()->getUrl(Article::ARTICLE_CONVERSION));
});

test('картинка внутри записки имеет мобильную копию и сохраняет место до загрузки', function (): void {
    $article = articleWithImages();
    $media = $article->bodyImages()->first();

    expect($media->hasGeneratedConversion(Article::ARTICLE_MOBILE_CONVERSION))->toBeTrue();

    $this->get(route('articles.show', $article))
        ->assertOk()
        ->assertSee('srcset="'.$media->getUrl(Article::ARTICLE_MOBILE_CONVERSION).' 800w, '.$media->getUrl(Article::ARTICLE_CONVERSION).' 900w"', escape: false)
        ->assertSee('width="900" height="600"', escape: false)
        ->assertSee('fetchpriority="high" />', escape: false);
});

test('плитка раздела показывает уменьшенную копию картинки предпоказа', function (): void {
    $article = articleWithImages()->fresh();

    $this->get(route('articles.index'))
        ->assertOk()
        ->assertSee($article->previewCardUrl(), escape: false);
});

test('гость видит в перечне только опубликованные записки', function (): void {
    $published = Article::factory()->create(['title' => 'Опубликованная записка']);
    $draft = Article::factory()->draft()->create(['title' => 'Черновик записки']);

    $this->get(route('articles.index'))
        ->assertOk()
        ->assertSeeText('Опубликованная записка')
        ->assertDontSeeText('Черновик записки')
        ->assertSee(route('articles.show', $published), escape: false)
        ->assertDontSee(route('articles.show', $draft), escape: false);
});

test('перечень сортирует записки по убыванию даты публикации', function (): void {
    $older = Article::factory()->publishedAt('2026-09-01 10:00:00')->create(['title' => 'Ранняя записка']);
    $newer = Article::factory()->publishedAt('2026-09-18 10:00:00')->create(['title' => 'Поздняя записка']);

    $html = (string) $this->get(route('articles.index'))->assertOk()->getContent();

    expect(mb_strpos($html, $newer->title))->toBeLessThan(mb_strpos($html, $older->title));
});

test('перечень разбит по двенадцать записок на странице', function (): void {
    $articles = Article::factory()->count(Articles::PER_PAGE + 1)->create();

    $last = $articles->sortBy('id')->first();

    expect(Articles::PER_PAGE)->toBe(12);

    $previousPaginationView = Paginator::$defaultView;
    Paginator::defaultView('livewire::tailwind');

    try {
        $this->get('/articles')
            ->assertOk()
            ->assertDontSeeText($last->title)
            ->assertSee('href="'.route('articles.index').'?page=2"', escape: false);

        $this->get('/articles?topic=video')
            ->assertOk()
            ->assertSee('href="'.route('articles.index').'?topic=video&amp;page=2"', escape: false);

        $this->get('/articles?page=2')->assertOk()->assertSeeText($last->title);
    } finally {
        Paginator::defaultView($previousPaginationView);
    }
});

test('пустой раздел показывает пояснение вместо плитки', function (): void {
    $this->get(route('articles.index'))
        ->assertOk()
        ->assertSeeText('Пока ни одной записки не опубликовано.');
});

test('публичная пагинация нормализует первую страницу и отвергает неверную', function (): void {
    Article::factory()->count(13)->create();

    $this->get('/articles?page=1&utm_source=test')
        ->assertStatus(301)
        ->assertRedirect(route('articles.index').'?utm_source=test');

    foreach (['0', '-1', 'abc', '01', '999999', '2.5'] as $page) {
        $this->get('/articles?page='.$page)->assertNotFound();
    }

    $this->get('/articles?page[]=2')->assertNotFound();

    $this->get('/articles?page=2&utm_source=test&yclid=123')
        ->assertOk()
        ->assertSee('rel="canonical" href="'.route('articles.index').'?page=2"', escape: false);
});

test('canonical перечня сохраняет произвольные параметры фильтра', function (): void {
    Article::factory()->count(13)->create();

    $html = (string) $this->get('/articles?page=2&topic=video&sort=recent&utm_source=test&yclid=123')
        ->assertOk()
        ->getContent();
    $document = new DOMDocument;
    $document->loadHTML(source: $html, options: LIBXML_NOERROR | LIBXML_NOWARNING);
    $head = new DOMXPath($document);
    $canonicalUrl = route('articles.index').'?page=2&topic=video&sort=recent';

    expect($head->query('/html/head/link[@rel="canonical"]')->item(0)?->getAttribute('href'))->toBe($canonicalUrl)
        ->and($head->query('/html/head/meta[@property="og:url"]')->item(0)?->getAttribute('content'))->toBe($canonicalUrl);
});

test('страница записки показывает заголовок, дату и собранный текст', function (): void {
    $article = Article::factory()->publishedAt('2026-09-18 10:00:00')->create([
        'title' => 'Как мы считаем цену',
        'body' => "## Подзаголовок\n\nАбзац со **важным** словом.",
    ]);

    $this->get(route('articles.show', $article))
        ->assertOk()
        ->assertSeeText('Как мы считаем цену')
        ->assertSeeText('18 сентября 2026')
        ->assertSee('<h2>Подзаголовок</h2>', escape: false)
        ->assertSee('<strong>важным</strong>', escape: false);
});

test('заголовок вкладки страницы записки — её собственный заголовок', function (): void {
    $article = Article::factory()->create(['title' => 'Заголовок записки']);

    $this->get(route('articles.show', $article))
        ->assertOk()
        ->assertSee('<title>Заголовок записки — '.config('app.name').'</title>', escape: false);
});

test('сырой HTML из разметки в ответ не попадает', function (): void {
    $article = Article::factory()->create([
        'body' => "Текст <script>alert(1)</script> дальше\n\n<div onclick=\"steal()\">блок</div>\n\n"
            .'<img src="x" onerror="alert(2)">',
    ]);

    $response = $this->get(route('articles.show', $article))->assertOk();

    expect((string) $response->getContent())
        ->not->toContain('<script>alert(1)</script>')
        ->not->toContain('onerror="alert(2)"')
        ->not->toContain('onclick="steal()"');
});

test('черновик и неизвестный адрес отвечают 404', function (): void {
    $draft = Article::factory()->draft()->create();

    $this->get(route('articles.show', $draft))->assertNotFound();
    $this->get('/articles/takogo-adresa-net')->assertNotFound();
});

test('вкладка «Записки» есть в меню публичной части и ведёт на перечень', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSeeText('Записки')
        ->assertSee(route('articles.index'), escape: false);
});

test('меню публичной части видно на обеих страницах раздела', function (): void {
    $article = Article::factory()->create();

    foreach ([route('articles.index'), route('articles.show', $article)] as $url) {
        $this->get($url)
            ->assertOk()
            ->assertSeeText('Главная')
            ->assertSeeText('Записки')
            ->assertSeeText('Контакты');
    }
});

test('раздел записок открыт и вошедшему пользователю', function (): void {
    $article = Article::factory()->create(['title' => 'Записка для всех']);

    $this->actingAs(User::factory()->create());

    $this->get(route('articles.index'))->assertOk()->assertSeeText('Записка для всех');
    $this->get(route('articles.show', $article))->assertOk();
});

test('страницы раздела отложенными не помечены', function (): void {
    $article = Article::factory()->create();

    foreach ([route('articles.index'), route('articles.show', $article)] as $url) {
        expect((string) $this->get($url)->getContent())->not->toContain('__lazyLoad');
    }
});

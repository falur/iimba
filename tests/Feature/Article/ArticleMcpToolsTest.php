<?php

declare(strict_types=1);

use App\Actions\Article\ArticleImageRejectedException;
use App\Actions\Article\ListArticles;
use App\Actions\Article\ReceiveArticleImage;
use App\Data\Article\ArticleImageSourceData;
use App\Data\Article\ArticleListRequestData;
use App\Enums\ArticleState;
use App\Mcp\Servers\ArticlesServer;
use App\Mcp\Tools\CreateArticleTool;
use App\Mcp\Tools\ListArticlesTool;
use App\Mcp\Tools\ReadArticleTool;
use App\Mcp\Tools\UpdateArticleTool;
use App\Mcp\Tools\UploadArticleImageTool;
use App\Models\Article;
use App\Support\ArticleAttachments;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');
    Http::preventStrayRequests();
});

/**
 * Картинка, переданная содержимым файла: так её шлёт клиент, у которого файл
 * лежит на своём диске.
 *
 * @return array<string, string>
 */
function imagePayload(int $width = 24, int $height = 24): array
{
    return [
        'contents' => base64_encode(imageBytes(width: $width, height: $height)),
        'fileName' => 'preview.png',
    ];
}

/**
 * Временный адрес картинки, положенной так же, как её кладёт инструмент
 * загрузки изображения.
 */
function uploadedImageUrl(): string
{
    $attachments = app(ArticleAttachments::class);

    return $attachments->url($attachments->store(contents: imageBytes(width: 16, height: 16), extension: 'png'));
}

test('перечень записок отдаётся постранично по двенадцать и отбирается по состоянию', function (): void {
    Article::factory()->count(ListArticles::PER_PAGE)->create();
    Article::factory()->draft()->create(['title' => 'Черновик записки']);

    expect(ListArticles::PER_PAGE)->toBe(12);

    $first = app(ListArticles::class)->handle(new ArticleListRequestData(state: null, page: 1));

    expect($first->total)->toBe(13)
        ->and($first->articles)->toHaveCount(12)
        ->and($first->lastPage)->toBe(2);

    $second = app(ListArticles::class)->handle(new ArticleListRequestData(state: null, page: 2));

    expect($second->articles)->toHaveCount(1);

    $drafts = app(ListArticles::class)->handle(new ArticleListRequestData(state: ArticleState::Draft, page: 1));

    expect($drafts->total)->toBe(1)
        ->and($drafts->articles[0]->title)->toBe('Черновик записки')
        ->and($drafts->articles[0]->state)->toBe(ArticleState::Draft);
});

test('инструмент перечня отдаёт записки клиенту', function (): void {
    Article::factory()->create(['title' => 'Опубликованная записка', 'slug' => 'opublikovannaya']);
    Article::factory()->draft()->create(['title' => 'Черновик записки']);

    ArticlesServer::tool(ListArticlesTool::class, ['state' => 'published'])
        ->assertHasNoErrors()
        ->assertSee('"title":"Опубликованная записка"')
        ->assertSee('"slug":"opublikovannaya"')
        ->assertSee('"state":"published"')
        ->assertSee('"total":1')
        ->assertDontSee('Черновик записки');
});

test('инструмент чтения отдаёт записку целиком по номеру и по адресу', function (): void {
    $article = Article::factory()->create(['title' => 'Записка о ценах', 'slug' => 'zapiska-o-cenah']);

    foreach ([['id' => $article->id], ['slug' => 'zapiska-o-cenah']] as $reference) {
        ArticlesServer::tool(ReadArticleTool::class, $reference)
            ->assertHasNoErrors()
            ->assertSee('"title":"Записка о ценах"')
            ->assertSee('"state":"published"')
            ->assertSee('"url":"'.route('articles.show', $article).'"');
    }
});

test('ненайденная записка возвращается ошибкой ввода и в журнал не пишется', function (): void {
    Log::spy();

    ArticlesServer::tool(ReadArticleTool::class, ['id' => 404])
        ->assertHasErrors(['Записка не найдена: проверьте номер или адрес.']);

    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('warning');
});

test('инструмент создания заводит записку с картинкой и возвращает публичную ссылку', function (): void {
    ArticlesServer::tool(CreateArticleTool::class, [
        'title' => 'Моя записка',
        'previewText' => 'Короткое описание',
        'body' => 'Текст записки',
        'isPublished' => true,
        'image' => imagePayload(),
    ])->assertHasNoErrors()->assertSee('"slug":"moya-zapiska"');

    $article = Article::query()->firstOrFail();

    expect($article->isPublished())->toBeTrue()
        ->and($article->previewImage())->not->toBeNull()
        ->and($article->preview_text)->toBe('Короткое описание');
});

test('SEO-поля проходят создание, чтение, пропуск и сброс через MCP', function (): void {
    ArticlesServer::tool(CreateArticleTool::class, [
        'title' => 'Моя записка',
        'previewText' => 'Короткое описание',
        'body' => 'Текст записки',
        'isPublished' => true,
        'seoTitle' => 'Ответ на вопрос',
        'seoDescription' => 'Полезное описание',
        'seoKeywords' => 'нейросети, статьи',
        'image' => imagePayload(),
    ])->assertHasNoErrors();

    $article = Article::query()->firstOrFail();

    ArticlesServer::tool(ReadArticleTool::class, ['id' => $article->id])
        ->assertHasNoErrors()
        ->assertSee('"seoTitle":"Ответ на вопрос"')
        ->assertSee('"seoDescription":"Полезное описание"')
        ->assertSee('"seoKeywords":"нейросети, статьи"');

    ArticlesServer::tool(UpdateArticleTool::class, ['id' => $article->id, 'title' => 'Другое имя'])
        ->assertHasNoErrors();

    expect($article->fresh()->seo_title)->toBe('Ответ на вопрос');

    ArticlesServer::tool(UpdateArticleTool::class, [
        'id' => $article->id,
        'seoTitle' => null,
        'seoDescription' => '',
        'seoKeywords' => null,
    ])->assertHasNoErrors();

    $article->refresh();

    expect($article->seo_title)->toBeNull()
        ->and($article->seo_description)->toBeNull()
        ->and($article->seo_keywords)->toBeNull();

    ArticlesServer::tool(ReadArticleTool::class, ['id' => $article->id])
        ->assertHasNoErrors()
        ->assertSee('"seoTitle":null')
        ->assertSee('"seoDescription":null')
        ->assertSee('"seoKeywords":null');
});

test('созданная через MCP записка без признака публикации остаётся черновиком', function (): void {
    ArticlesServer::tool(CreateArticleTool::class, [
        'title' => 'Черновик из нейронки',
        'previewText' => 'Короткое описание',
        'body' => 'Текст записки',
        'image' => imagePayload(),
    ])->assertHasNoErrors();

    $article = Article::query()->firstOrFail();

    expect($article->isPublished())->toBeFalse();

    $this->get(route('articles.show', $article))->assertNotFound();
});

test('записка без картинки предпоказа через MCP не создаётся', function (): void {
    ArticlesServer::tool(CreateArticleTool::class, [
        'title' => 'Моя записка',
        'previewText' => 'Короткое описание',
        'body' => 'Текст записки',
        'image' => [],
    ])->assertHasErrors();

    expect(Article::query()->count())->toBe(0);
});

test('инструмент изменения правит только названные поля и публикует записку', function (): void {
    $article = Article::factory()->draft()->create(['title' => 'Старый заголовок']);
    $article->addMediaFromDisk(
        app(ArticleAttachments::class)->store(contents: imageBytes(width: 8, height: 8), extension: 'png'),
        's3',
    )->toMediaCollection(Article::PREVIEW_COLLECTION);

    $body = $article->body;

    ArticlesServer::tool(UpdateArticleTool::class, [
        'id' => $article->id,
        'title' => 'Новый заголовок',
        'isPublished' => true,
    ])->assertHasNoErrors();

    $article->refresh();

    expect($article->title)->toBe('Новый заголовок')
        ->and($article->body)->toBe($body)
        ->and($article->isPublished())->toBeTrue()
        ->and($article->previewImage())->not->toBeNull();

    $this->get(route('articles.show', $article))->assertOk()->assertSeeText('Новый заголовок');
});

test('инструмент изменения снимает записку с публикации', function (): void {
    $article = Article::factory()->create();
    $article->addMediaFromDisk(
        app(ArticleAttachments::class)->store(contents: imageBytes(width: 8, height: 8), extension: 'png'),
        's3',
    )->toMediaCollection(Article::PREVIEW_COLLECTION);

    ArticlesServer::tool(UpdateArticleTool::class, [
        'slug' => $article->slug,
        'isPublished' => false,
    ])->assertHasNoErrors();

    expect($article->refresh()->isPublished())->toBeFalse();

    $this->get(route('articles.show', $article))->assertNotFound();
});

test('инструмент загрузки изображения возвращает временный адрес', function (): void {
    ArticlesServer::tool(UploadArticleImageTool::class, imagePayload(width: 16, height: 16))
        ->assertHasNoErrors()
        ->assertSee(ArticleAttachments::DIRECTORY);
});

test('загруженное инструментом изображение после сохранения доступно по постоянному адресу', function (): void {
    $address = uploadedImageUrl();

    ArticlesServer::tool(CreateArticleTool::class, [
        'title' => 'Записка с картинкой',
        'previewText' => 'Короткое описание',
        'body' => 'Текст ![Схема]('.$address.') дальше',
        'isPublished' => true,
        'image' => imagePayload(),
    ])->assertHasNoErrors();

    $article = Article::query()->firstOrFail();
    $media = $article->bodyImages()->first();

    expect($article->bodyImages())->toHaveCount(1)
        ->and($article->body)->toContain($media->getUrl(Article::ARTICLE_CONVERSION))
        ->and($article->body)->not->toContain(ArticleAttachments::DIRECTORY)
        ->and(Storage::disk('s3')->exists($media->getPathRelativeToRoot()))->toBeTrue();

    $this->get(route('articles.show', $article))
        ->assertOk()
        ->assertSee($media->getUrl(Article::ARTICLE_CONVERSION), escape: false);
});

test('приём файла отклоняет недопустимый тип', function (): void {
    ArticlesServer::tool(UploadArticleImageTool::class, [
        'contents' => base64_encode('обычный текст, а не картинка'),
        'fileName' => 'note.txt',
    ])->assertHasErrors(['Такой тип картинки не принимается. Допустимы png, jpeg, webp, gif и svg.']);
});

test('приём файла принимает SVG и под подменённым именем сохраняет его с расширением svg', function (string $contents): void {
    // SVG — обычный формат картинки, и перечень типов его не исключает.
    // Тип при этом читается из самих байтов: SVG — текст, двоичной сигнатуры
    // у него нет, и имени файла приём не верит ни в ту, ни в другую сторону.
    // Утилита разбора узнаёт SVG по самому началу файла, поэтому пустая строка
    // или комментарий перед корневым элементом уводят её в «просто текст» —
    // картинкой разметка от этого быть не перестаёт.
    $path = app(ReceiveArticleImage::class)->handle(new ArticleImageSourceData(
        url: null,
        contents: base64_encode($contents),
        fileName: 'shema.png',
    ));

    expect($path)->toEndWith('.svg')
        ->and(app(ArticleAttachments::class)->exists($path))->toBeTrue()
        ->and(Storage::disk('s3')->get($path))->toBe($contents);
})->with('векторная картинка');

test('приём файла отличает SVG от прочей разметки', function (string $contents): void {
    // Корневой элемент — это и есть ответ на вопрос, картинка ли перед нами.
    // Разбор до первого элемента доходит, а дальше не идёт: от документа
    // нужно одно имя.
    expect(app(ArticleAttachments::class)->mediaTypeOf($contents))->not->toBe('image/svg+xml');
})->with('содержимое, картинкой не являющееся');

test('каталог отвечает за формат файла, а не за его целость', function (): void {
    // Оборванная разметка — корень `svg` есть, а закрывающих элементов нет —
    // картинкой считается: имя корня прочитано раньше, чем разбор споткнулся.
    // Это ровно то же, что каталог делает с растром: у обрезанного PNG утилита
    // разбора видит сигнатуру и называет его картинкой, хотя браузер такой
    // файл тоже не нарисует. Каталог отвечает на вопрос «какого файл формата»,
    // а не «цел ли он», и вектор здесь не строже растра.
    $attachments = app(ArticleAttachments::class);

    expect($attachments->mediaTypeOf('<svg xmlns="http://www.w3.org/2000/svg"><rect>'))->toBe('image/svg+xml')
        ->and($attachments->mediaTypeOf(substr(string: imageBytes(width: 8, height: 8), offset: 0, length: 20)))->toBe('image/png');
});

test('приём файла содержимое, картинкой не являющееся, в каталог не кладёт', function (string $contents): void {
    // Дверь приёма от AI-клиента обязана отвечать на те же байты то же самое,
    // что форма административной части и редактор полного текста: наборы
    // у всех трёх общие.
    expect(fn (): string => app(ReceiveArticleImage::class)->handle(new ArticleImageSourceData(
        url: null,
        contents: base64_encode($contents),
        fileName: 'shema.svg',
    )))->toThrow(ArticleImageRejectedException::class);

    expect(Storage::disk('s3')->files(ArticleAttachments::DIRECTORY))->toBeEmpty();
})->with('содержимое, картинкой не являющееся');

test('описание инструмента загрузки называет тот же перечень форматов, что и правило приёма', function (): void {
    // Описание — то, по чему AI-клиент решает, что присылать. Разойдясь
    // с правилом, оно обещает приём, которого не будет, или скрывает тот,
    // который есть.
    expect(app(UploadArticleImageTool::class)->description())
        ->toContain('Допустимы '.ArticleAttachments::allowedFormats().' не больше 10 МБ.');
});

test('приём файла отклоняет превышение размера', function (): void {
    expect(ArticleAttachments::MAX_BYTES)->toBe(10 * 1024 * 1024)
        ->and(ReceiveArticleImage::TIMEOUT_SECONDS)->toBe(30);

    ArticlesServer::tool(UploadArticleImageTool::class, [
        'contents' => base64_encode(str_repeat('a', ArticleAttachments::MAX_BYTES + 1)),
        'fileName' => 'big.png',
    ])->assertHasErrors(['Картинка больше 10 МБ.']);
});

test('приём файла отклоняет адрес приватного диапазона и чужую схему', function (string $url, string $reason): void {
    ArticlesServer::tool(UploadArticleImageTool::class, ['url' => $url])->assertHasErrors([$reason]);
})->with([
    'приватная сеть' => ['http://127.0.0.1/picture.png', 'Адрес картинки ведёт в приватную сеть.'],
    'внутренний адрес' => ['http://10.0.0.5/picture.png', 'Адрес картинки ведёт в приватную сеть.'],
    'localhost' => ['http://localhost/picture.png', 'Адрес картинки ведёт в приватную сеть.'],
    'чужая схема' => ['file:///etc/passwd', 'Адрес картинки принимается только по http или https.'],
]);

test('картинка по публичному адресу принимается, а переадресации не выполняются', function (): void {
    Http::fake([
        'https://93.184.216.34/*' => Http::response(imageBytes(width: 12, height: 12), 200),
    ]);

    $path = app(ReceiveArticleImage::class)->handle(new ArticleImageSourceData(
        url: 'https://93.184.216.34/picture.png',
        contents: null,
        fileName: null,
    ));

    expect(app(ArticleAttachments::class)->exists($path))->toBeTrue();

    Http::assertSent(fn ($request): bool => $request->url() === 'https://93.184.216.34/picture.png');
});

test('недоступный источник картинки возвращается ошибкой ввода', function (): void {
    Http::fake([
        'https://93.184.216.34/*' => Http::response('', 404),
    ]);

    ArticlesServer::tool(UploadArticleImageTool::class, [
        'url' => 'https://93.184.216.34/missing.png',
    ])->assertHasErrors(['Источник картинки ответил кодом 404.']);
});

test('сервер объявляет все пять инструментов', function (): void {
    $names = array_map(
        static fn (string $tool): string => app($tool)->name(),
        [
            ListArticlesTool::class,
            ReadArticleTool::class,
            CreateArticleTool::class,
            UpdateArticleTool::class,
            UploadArticleImageTool::class,
        ],
    );

    expect($names)->toBe([
        'list_articles',
        'read_article',
        'create_article',
        'update_article',
        'upload_article_image',
    ]);
});

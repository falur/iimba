<?php

declare(strict_types=1);

use App\Actions\Article\ArticleWithoutPreviewImageException;
use App\Actions\Article\BuildArticleSlug;
use App\Actions\Article\PruneArticleAttachments;
use App\Actions\Article\SaveArticle;
use App\Data\Article\ArticleData;
use App\Models\Article;
use App\Support\ArticleAttachments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function (): void {
    Storage::fake('s3');
});

/**
 * Временная картинка, положенная во временный каталог так же, как её кладёт
 * редактор административной части и инструмент MCP. Возвращает её адрес
 * для разметки.
 */
function storedAttachment(string $extension = 'png', int $width = 16, int $height = 16): string
{
    $attachments = app(ArticleAttachments::class);

    return $attachments->url($attachments->store(
        contents: imageBytes(width: $width, height: $height),
        extension: $extension,
    ));
}

/**
 * Стороны уменьшенной копии картинки медиатеки в пикселях.
 *
 * @return array<int, int>
 */
function conversionSize(Media $media, string $conversion): array
{
    $size = getimagesize(Storage::disk('s3')->path($media->getPathRelativeToRoot($conversion)));

    return [(int) $size[0], (int) $size[1]];
}

/**
 * Данные записки: заполнено ровно то, что задаёт вызывающий. Новая картинка
 * предпоказа кладётся во временный каталог сама, а `withPreviewImage: false`
 * оставляет записке ту, что у неё уже есть.
 */
function articleData(
    string $title = 'Моя записка',
    string $body = 'Текст записки',
    bool $isPublished = true,
    ?string $slug = null,
    ?string $previewImagePath = null,
    bool $withPreviewImage = true,
): ArticleData {
    $attachments = app(ArticleAttachments::class);

    if ($withPreviewImage) {
        $previewImagePath ??= $attachments->store(contents: imageBytes(width: 32, height: 32), extension: 'png');
    } else {
        $previewImagePath = null;
    }

    return new ArticleData(
        title: $title,
        previewText: 'Короткое описание записки',
        body: $body,
        isPublished: $isPublished,
        slug: $slug,
        previewImagePath: $previewImagePath,
    );
}

test('адрес записки строится транслитерацией заголовка в латиницу', function (): void {
    $article = app(SaveArticle::class)->handle(articleData(title: 'Моя записка'));

    expect($article->slug)->toBe('moya-zapiska');
});

test('записка с занятым адресом получает адрес с номером записки', function (): void {
    $first = app(SaveArticle::class)->handle(articleData(title: 'Моя записка'));
    $second = app(SaveArticle::class)->handle(articleData(title: 'Моя записка'));

    expect($first->slug)->toBe('moya-zapiska')
        ->and($second->slug)->toBe('moya-zapiska-'.$second->id);
});

test('заголовок без транслитерируемых знаков тоже даёт рабочий адрес', function (): void {
    $article = app(SaveArticle::class)->handle(articleData(title: '!!! ???'));

    expect($article->slug)->toBe((string) $article->id)
        ->and(Article::query()->where(column: 'slug', operator: '=', value: $article->slug)->exists())->toBeTrue();
});

test('заданный вручную адрес сохраняется как есть', function (): void {
    $article = app(SaveArticle::class)->handle(articleData(title: 'Моя записка', slug: 'svoy-adres'));

    expect($article->slug)->toBe('svoy-adres');
});

test('повторное сохранение записки её собственный адрес номером не портит', function (): void {
    $article = app(SaveArticle::class)->handle(articleData(title: 'Моя записка'));

    $article = app(SaveArticle::class)->handle(
        data: articleData(title: 'Моя записка', withPreviewImage: false),
        article: $article,
    );

    expect($article->slug)->toBe('moya-zapiska');
});

test('изменение заголовка сохраняет адрес до явной правки', function (): void {
    $article = app(SaveArticle::class)->handle(articleData(title: 'Первый заголовок'));

    $article = app(SaveArticle::class)->handle(
        data: articleData(title: 'Второй заголовок', withPreviewImage: false),
        article: $article,
    );

    expect($article->slug)->toBe('pervyy-zagolovok')
        ->and(DB::table('article_slug_redirects')->count())->toBe(0);
});

test('смена адреса создаёт историю и возврат не создаёт петлю', function (): void {
    $article = app(SaveArticle::class)->handle(articleData(slug: 'pervyy'));

    $article = app(SaveArticle::class)->handle(
        data: articleData(slug: 'vtoroy', withPreviewImage: false),
        article: $article,
    );

    $this->get('/articles/pervyy')->assertRedirect(route('articles.show', ['article' => 'vtoroy']))->assertStatus(301);

    $article = app(SaveArticle::class)->handle(
        data: articleData(slug: 'pervyy', withPreviewImage: false),
        article: $article,
    );

    expect($article->slug)->toBe('pervyy')
        ->and(DB::table('article_slug_redirects')->pluck('slug')->all())->toBe(['vtoroy']);

    $this->get('/articles/pervyy')->assertOk();
    $this->get('/articles/vtoroy')->assertRedirect(route('articles.show', ['article' => 'pervyy']))->assertStatus(301);
});

test('занятые текущий, исторический и суффикс получают свободный адрес', function (): void {
    $first = app(SaveArticle::class)->handle(articleData(slug: 'obshchiy'));
    $first = app(SaveArticle::class)->handle(
        data: articleData(slug: 'novyy', withPreviewImage: false),
        article: $first,
    );
    $second = app(SaveArticle::class)->handle(articleData(slug: 'vremennyy'));
    $third = app(SaveArticle::class)->handle(articleData(slug: 'obshchiy-'.$second->id));
    $second = app(SaveArticle::class)->handle(
        data: articleData(slug: 'obshchiy', withPreviewImage: false),
        article: $second,
    );

    expect($first->slug)->toBe('novyy')
        ->and($second->slug)->toBe('obshchiy-'.$second->id.'-2')
        ->and($third->slug)->toBe('obshchiy-'.$second->id);
});

test('черновик и удалённая записка не раскрываются по старому адресу', function (): void {
    $article = app(SaveArticle::class)->handle(articleData(slug: 'pervyy'));
    $article = app(SaveArticle::class)->handle(
        data: articleData(slug: 'vtoroy', isPublished: false, withPreviewImage: false),
        article: $article,
    );

    $this->get('/articles/pervyy')->assertNotFound();
    $this->get('/articles/vtoroy')->assertNotFound();

    $article->delete();

    expect(DB::table('article_slug_redirects')->count())->toBe(0);
    $this->get('/articles/pervyy')->assertNotFound();
});

test('записка без картинки предпоказа не сохраняется', function (): void {
    expect(fn (): Article => app(SaveArticle::class)->handle(articleData(withPreviewImage: false)))
        ->toThrow(ArticleWithoutPreviewImageException::class);

    expect(Article::query()->count())->toBe(0);
});

test('картинка предпоказа переезжает в медиатеку записки', function (): void {
    $attachments = app(ArticleAttachments::class);
    $path = $attachments->store(contents: imageBytes(width: 32, height: 32), extension: 'png');

    $article = app(SaveArticle::class)->handle(articleData(previewImagePath: $path));

    expect($article->previewImage())->not->toBeNull()
        ->and($attachments->exists($path))->toBeFalse();
});

test('сохранение переносит временные картинки разметки в медиатеку и переписывает их адреса', function (): void {
    $address = storedAttachment();

    $article = app(SaveArticle::class)->handle(
        articleData(body: 'Начало текста

![Схема]('.$address.')

Конец текста'),
    );

    $media = $article->bodyImages()->first();

    expect($article->bodyImages())->toHaveCount(1)
        ->and($article->body)->not->toContain(ArticleAttachments::DIRECTORY)
        ->and($article->body)->toContain($media->getUrl(Article::ARTICLE_CONVERSION))
        ->and(app(ArticleAttachments::class)->pathFor($address))->not->toBeNull()
        ->and(Storage::disk('s3')->exists((string) app(ArticleAttachments::class)->pathFor($address)))->toBeFalse();
});

test('несобравшаяся копия оставляет в разметке адрес оригинала, а не мёртвый', function (): void {
    // Копия для текста собирается без очереди, но собирается не для всякого
    // файла временного каталога. Адрес уходит в текст записки навсегда,
    // поэтому мёртвым он быть не может — плитка в той же беде показывает
    // оригинал.
    $attachments = app(ArticleAttachments::class);
    $address = $attachments->url($attachments->store(contents: 'вложение прежнего выпуска', extension: 'txt'));

    $article = app(SaveArticle::class)->handle(articleData(body: '![Схема]('.$address.')'));

    $media = $article->bodyImages()->first();

    expect($media->hasGeneratedConversion(Article::ARTICLE_CONVERSION))->toBeFalse()
        ->and($article->body)->toContain($media->getUrl())
        ->and($article->body)->not->toContain(Article::ARTICLE_CONVERSION);
});

test('картинка, убранная из текста, из медиатеки исчезает', function (): void {
    $kept = storedAttachment();
    $removed = storedAttachment();

    $article = app(SaveArticle::class)->handle(
        articleData(body: '![Первая]('.$kept.') ![Вторая]('.$removed.')'),
    );

    expect($article->bodyImages())->toHaveCount(2);

    $survivor = $article->bodyImages()->first();

    $article = app(SaveArticle::class)->handle(
        data: articleData(body: '![Первая]('.$survivor->getUrl(Article::ARTICLE_CONVERSION).')', withPreviewImage: false),
        article: $article,
    );

    expect($article->bodyImages())->toHaveCount(1)
        ->and($article->bodyImages()->first()->getKey())->toBe($survivor->getKey())
        ->and($article->body)->toContain($survivor->getUrl(Article::ARTICLE_CONVERSION));
});

test('картинка предпоказа получает копию под карточку плитки', function (): void {
    $attachments = app(ArticleAttachments::class);
    $path = $attachments->store(contents: imageBytes(width: 1200, height: 1200), extension: 'png');

    $article = app(SaveArticle::class)->handle(articleData(previewImagePath: $path));

    // Копия карточки собирается очередью, поэтому объект в памяти узнаёт о ней
    // только перечитанным: страница всё равно берёт записку из базы.
    $article = $article->fresh();
    $media = $article->previewImage();

    expect($media->hasGeneratedConversion(Article::CARD_CONVERSION))->toBeTrue()
        ->and(conversionSize(media: $media, conversion: Article::CARD_CONVERSION))
        ->toBe([Article::CARD_WIDTH, Article::CARD_HEIGHT])
        ->and($article->previewCardUrl())->toBe($media->getUrl(Article::CARD_CONVERSION));
});

test('подготовка старого медиа заполняет размеры и повторяется после ошибки', function (): void {
    $article = Article::factory()->create();
    $path = app(ArticleAttachments::class)->store(contents: imageBytes(width: 1200, height: 630), extension: 'png');
    $media = $article->addMediaFromDisk($path, 's3')->toMediaCollection(Article::PREVIEW_COLLECTION);
    $original = Storage::disk('s3')->get($media->getPathRelativeToRoot());

    Storage::disk('s3')->put($media->getPathRelativeToRoot(), 'broken');
    Log::spy();
    $this->artisan('seo:prepare-media')->assertExitCode(1);
    Log::shouldHaveReceived('warning')->once()->withArgs(
        static fn (string $message): bool => str_contains($message, 'article_id='.$article->getKey())
            && str_contains($message, 'media_id='.$media->getKey()),
    );

    Storage::disk('s3')->put($media->getPathRelativeToRoot(), $original);
    $this->artisan('seo:prepare-media')->assertExitCode(0);

    $media->refresh();

    expect($media->getCustomProperty('width'))->toBe(1200)
        ->and($media->getCustomProperty('height'))->toBe(630)
        ->and($media->hasGeneratedConversion(Article::SEO_CONVERSION))->toBeTrue();

    $this->artisan('seo:prepare-media')->assertExitCode(0);
});

test('картинка текста вписывается в ширину колонки и пропорции не рвёт', function (): void {
    $article = app(SaveArticle::class)->handle(
        articleData(body: '![Схема]('.storedAttachment(width: 2400, height: 1200).')'),
    );

    $media = $article->bodyImages()->first();

    expect(conversionSize(media: $media, conversion: Article::ARTICLE_CONVERSION))
        ->toBe([Article::ARTICLE_MAX_SIDE, intdiv(num1: Article::ARTICLE_MAX_SIDE, num2: 2)])
        ->and(conversionSize(media: $media, conversion: Article::ARTICLE_MOBILE_CONVERSION))
        ->toBe([Article::ARTICLE_MOBILE_MAX_SIDE, intdiv(num1: Article::ARTICLE_MOBILE_MAX_SIDE, num2: 2)])
        ->and($article->body)->toContain($media->getUrl(Article::ARTICLE_CONVERSION));
});

test('картинка в SVG обходится без уменьшенной копии и остаётся в разметке оригиналом', function (): void {
    // Уменьшенные копии медиатека собирает растровыми средствами, и векторный
    // файл ими не читается — копии у него не будет. Уменьшать в нём и нечего:
    // он вписывается в любой размер сам. Оба адреса берутся деградирующим
    // способом, поэтому и плитка, и разметка показывают сам SVG, а не мёртвый
    // адрес несобравшейся копии.
    $attachments = app(ArticleAttachments::class);
    $preview = $attachments->store(contents: svgBytes(width: 1200, height: 1200), extension: 'svg');
    $inText = $attachments->url($attachments->store(contents: svgBytes(width: 2400, height: 1200), extension: 'svg'));

    $article = app(SaveArticle::class)->handle(
        articleData(previewImagePath: $preview, body: '![Схема]('.$inText.')'),
    )->fresh();

    $previewMedia = $article->previewImage();
    $bodyMedia = $article->bodyImages()->first();

    expect($previewMedia->mime_type)->toBe('image/svg+xml')
        ->and($previewMedia->hasGeneratedConversion(Article::CARD_CONVERSION))->toBeFalse()
        ->and($article->previewCardUrl())->toBe($previewMedia->getUrl())
        ->and($bodyMedia->mime_type)->toBe('image/svg+xml')
        ->and($bodyMedia->hasGeneratedConversion(Article::ARTICLE_CONVERSION))->toBeFalse()
        ->and($article->body)->toContain($bodyMedia->getUrl())
        ->and($article->body)->not->toContain(ArticleAttachments::DIRECTORY)
        ->and(Storage::disk('s3')->get($bodyMedia->getPathRelativeToRoot()))->toBe(svgBytes(width: 2400, height: 1200));
});

test('картинка в SVG переживает следующее сохранение записки', function (): void {
    // Картинку, на которую разметка не ссылается, сохранение убирает,
    // а ссылку ищет по идентификатору файла медиатеки. Адрес SVG — это адрес
    // оригинала, и он обязан считаться ссылкой так же, как адрес копии.
    $attachments = app(ArticleAttachments::class);
    $address = $attachments->url($attachments->store(contents: svgBytes(), extension: 'svg'));

    $article = app(SaveArticle::class)->handle(articleData(body: '![Схема]('.$address.')'));

    expect($article->bodyImages())->toHaveCount(1);

    $media = $article->bodyImages()->first();

    $article = app(SaveArticle::class)->handle(
        data: articleData(body: $article->body, withPreviewImage: false),
        article: $article,
    );

    expect($article->bodyImages())->toHaveCount(1)
        ->and($article->bodyImages()->first()->getKey())->toBe($media->getKey())
        ->and(Storage::disk('s3')->exists($media->getPathRelativeToRoot()))->toBeTrue();
});

test('картинка текста меньше колонки не растягивается', function (): void {
    $article = app(SaveArticle::class)->handle(
        articleData(body: '![Схема]('.storedAttachment(width: 400, height: 200).')'),
    );

    $media = $article->bodyImages()->first();

    expect(conversionSize(media: $media, conversion: Article::ARTICLE_CONVERSION))->toBe([400, 200]);
});

test('чужой адрес в разметке остаётся нетронутым', function (): void {
    $article = app(SaveArticle::class)->handle(
        articleData(body: '![Чужая](https://example.test/images/picture.png)'),
    );

    expect($article->body)->toContain('https://example.test/images/picture.png')
        ->and($article->bodyImages())->toHaveCount(0);
});

test('удаление записки уносит обе её коллекции картинок', function (): void {
    $article = app(SaveArticle::class)->handle(articleData(body: '![Схема]('.storedAttachment().')'));

    $paths = [];

    foreach ([$article->previewImage(), ...$article->bodyImages()->all()] as $media) {
        $paths[] = $media->getPathRelativeToRoot();
    }

    expect($paths)->toHaveCount(2);

    $article->delete();

    foreach ($paths as $path) {
        expect(Storage::disk('s3')->exists($path))->toBeFalse();
    }

    expect(Article::query()->count())->toBe(0);
});

test('уборка удаляет временные картинки старше срока и не трогает те, что моложе', function (): void {
    $attachments = app(ArticleAttachments::class);

    $stale = $attachments->store(contents: imageBytes(width: 8, height: 8), extension: 'png');
    $fresh = $attachments->store(contents: imageBytes(width: 8, height: 8), extension: 'png');

    touch(
        Storage::disk('s3')->path($stale),
        now()->subHours(ArticleAttachments::RETENTION_HOURS + 1)->getTimestamp(),
    );

    $removed = app(PruneArticleAttachments::class)->handle();

    expect($removed)->toBe(1)
        ->and($attachments->exists($stale))->toBeFalse()
        ->and($attachments->exists($fresh))->toBeTrue();
});

test('адрес за пределами временного каталога переносом не считается', function (string $address): void {
    expect(app(ArticleAttachments::class)->pathFor($address))->toBeNull();
})->with([
    'чужой адрес' => 'https://example.test/images/picture.png',
    'выход из каталога' => 'https://example.test/'.ArticleAttachments::DIRECTORY.'/../../secret.env',
    'вложенный путь' => 'https://example.test/'.ArticleAttachments::DIRECTORY.'/nested/picture.png',
]);

test('опубликованная записка получает дату публикации, снятая с публикации теряет её', function (): void {
    $article = app(SaveArticle::class)->handle(articleData(isPublished: true));

    expect($article->isPublished())->toBeTrue()
        ->and($article->published_at)->not->toBeNull();

    $article = app(SaveArticle::class)->handle(
        data: articleData(isPublished: false, withPreviewImage: false),
        article: $article,
    );

    expect($article->isPublished())->toBeFalse()
        ->and($article->published_at)->toBeNull();

    $article = app(SaveArticle::class)->handle(
        data: articleData(isPublished: true, withPreviewImage: false),
        article: $article,
    );

    expect($article->isPublished())->toBeTrue()
        ->and($article->published_at)->not->toBeNull();
});

test('транслитерация адреса живёт одним правилом для обеих точек входа', function (): void {
    expect(app(BuildArticleSlug::class)->handle('Моя записка'))->toBe('moya-zapiska')
        ->and(app(BuildArticleSlug::class)->handle('!!!'))->toBe('');
});

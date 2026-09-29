<?php

declare(strict_types=1);

use App\Enums\StockImageType;
use App\Models\User;
use Carbon\CarbonInterval;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function (): void {
    Storage::fake('s3');

    // Превью картинки галереи считает очередь: здесь проверяется сам контур.
    Queue::fake();

    // Ожидание места в окне подменяется: проверяется поведение, а не часы.
    Sleep::fake();

    Config::set('pixabay.key', 'test-key');
    Config::set('pixabay.url', 'https://pixabay.test/api/');
    Config::set('pixabay.proxy', '');
});

/**
 * Аккаунт с заполненным профилем.
 */
function stockUser(): User
{
    return User::factory()->create();
}

/**
 * Одна картинка в ответе стока.
 *
 * @return array<string, scalar>
 */
function pixabayHit(int $id = 101, string $author = 'Аня'): array
{
    return [
        'id' => $id,
        'pageURL' => 'https://pixabay.test/photos/kot-'.$id.'/',
        'webformatURL' => 'https://cdn.pixabay.test/photo/'.$id.'_640.jpg',
        'webformatWidth' => 640,
        'webformatHeight' => 480,
        'largeImageURL' => 'https://cdn.pixabay.test/photo/'.$id.'_1280.jpg',
        'user' => $author,
    ];
}

/**
 * Ответ стока на запрос выдачи.
 *
 * @param  array<int, array<string, scalar>>  $hits
 * @return array<string, mixed>
 */
function pixabaySearchBody(array $hits, int $totalHits = 500): array
{
    return ['total' => $totalHits, 'totalHits' => $totalHits, 'hits' => $hits];
}

/**
 * Настоящий JPEG для подмены скачиваемого файла: уменьшение читает картинку
 * средствами PHP, поэтому подделать её строкой нельзя.
 */
function pixabayFileBody(int $width = 800, int $height = 600): string
{
    // Файл живёт, пока жив объект загрузки, поэтому читается он до конца
    // выражения, а не вложенным вызовом.
    $file = UploadedFile::fake()->image('кадр.jpg', width: $width, height: $height);

    return (string) file_get_contents((string) $file->getRealPath());
}

/**
 * Картинка в галерее пользователя.
 */
function stockGalleryImage(User $user, string $fileName): Media
{
    return $user->addMedia(UploadedFile::fake()->image($fileName, width: 40, height: 30))
        ->usingName(pathinfo(path: $fileName, flags: PATHINFO_FILENAME))
        ->usingFileName($fileName)
        ->toMediaCollection(User::GALLERY_COLLECTION);
}

test('контур стока недоступен без входа', function (string $method, string $uri): void {
    $this->json(method: $method, uri: $uri)->assertUnauthorized();
})->with([
    'страница выдачи' => ['GET', '/app/image-editor/stock-images?type=photo'],
    'добавление картинки' => ['POST', '/app/image-editor/gallery-images/from-stock'],
]);

test('контур стока недоступен аккаунту без заполненного профиля', function (string $method, string $uri): void {
    $this->actingAs(User::factory()->withoutProfile()->create())
        ->json(method: $method, uri: $uri)
        ->assertRedirect(route('profile'));
})->with([
    'страница выдачи' => ['GET', '/app/image-editor/stock-images?type=photo'],
    'добавление картинки' => ['POST', '/app/image-editor/gallery-images/from-stock'],
]);

test('выдача приходит по каждому виду картинки', function (StockImageType $type): void {
    Http::fake(['pixabay.test/*' => fn (): PromiseInterface => Http::response(pixabaySearchBody([pixabayHit()]))]);

    $this->actingAs(stockUser())
        ->getJson(route('image-editor.stock-images.index', ['type' => $type->value, 'query' => 'кот']))
        ->assertOk()
        ->assertJsonCount(count: 1, key: 'images')
        ->assertJsonPath('images.0.id', 101)
        ->assertJsonPath('images.0.previewUrl', 'https://cdn.pixabay.test/photo/101_640.jpg')
        ->assertJsonPath('images.0.previewWidth', 640)
        ->assertJsonPath('images.0.pageUrl', 'https://pixabay.test/photos/kot-101/')
        ->assertJsonPath('images.0.authorName', 'Аня')
        ->assertJsonPath('nextPage', 2)
        ->assertJsonPath('refusalMessage', null);

    Http::assertSent(fn (Request $request): bool => str_contains(
        haystack: $request->url(),
        needle: 'image_type='.$type->value,
    ));
})->with([
    'фото' => StockImageType::Photo,
    'рисунки' => StockImageType::Illustration,
]);

test('без указания порядка выдача идёт последними работами источника', function (): void {
    Http::fake(['pixabay.test/*' => fn (): PromiseInterface => Http::response(pixabaySearchBody([pixabayHit()]))]);

    $this->actingAs(stockUser())
        ->getJson(route('image-editor.stock-images.index', ['type' => 'photo', 'query' => 'кот']))
        ->assertOk();

    Http::assertSent(fn (Request $request): bool => str_contains(
        haystack: $request->url(),
        needle: 'order=latest',
    ));
});

test('выбранный порядок уходит источником и своей выдачей из кэша', function (): void {
    Http::fake(['pixabay.test/*' => fn (): PromiseInterface => Http::response(pixabaySearchBody([pixabayHit()]))]);

    $user = stockUser();

    foreach (['latest', 'popular'] as $order) {
        $this->actingAs($user)
            ->getJson(route('image-editor.stock-images.index', [
                'type' => 'photo',
                'query' => 'кот',
                'order' => $order,
            ]))
            ->assertOk()
            ->assertJsonCount(count: 1, key: 'images');
    }

    // Порядок входит в ключ кэша: выдача одного порядка не отвечает за другой.
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => str_contains(haystack: $request->url(), needle: 'order=popular'));
});

test('неизвестный порядок выдачи не принимается', function (): void {
    Http::fake();

    $this->actingAs(stockUser())
        ->getJson(route('image-editor.stock-images.index', ['type' => 'photo', 'order' => 'случайный']))
        ->assertUnprocessable();

    Http::assertNothingSent();
});

test('пустая строка поиска уходит запросом выдачи без слова поиска', function (): void {
    Http::fake(['pixabay.test/*' => fn (): PromiseInterface => Http::response(pixabaySearchBody([pixabayHit()]))]);

    $this->actingAs(stockUser())
        ->getJson(route('image-editor.stock-images.index', ['type' => 'photo']))
        ->assertOk()
        ->assertJsonCount(count: 1, key: 'images');

    Http::assertSent(fn (Request $request): bool => ! str_contains(haystack: $request->url(), needle: 'q=')
        && str_contains(haystack: $request->url(), needle: 'safesearch=true')
        && str_contains(haystack: $request->url(), needle: 'lang=ru'));
});

test('выдача кончается, когда доступных результатов больше нет', function (): void {
    Http::fake(['pixabay.test/*' => fn (): PromiseInterface => Http::response(pixabaySearchBody(hits: [pixabayHit()], totalHits: 12))]);

    $this->actingAs(stockUser())
        ->getJson(route('image-editor.stock-images.index', ['type' => 'photo', 'page' => 1]))
        ->assertOk()
        ->assertJsonPath('nextPage', null);
});

test('повторный поиск отвечает из кэша и наружу не уходит', function (): void {
    Http::fake(['pixabay.test/*' => fn (): PromiseInterface => Http::response(pixabaySearchBody([pixabayHit()]))]);

    $user = stockUser();

    foreach (range(start: 1, end: 2) as $ignored) {
        $this->actingAs($user)
            ->getJson(route('image-editor.stock-images.index', ['type' => 'photo', 'query' => 'кот']))
            ->assertOk()
            ->assertJsonCount(count: 1, key: 'images');
    }

    Http::assertSentCount(1);
});

test('повторный поиск читается из кэша и там, где классы из хранилища не восстанавливаются', function (): void {
    // На рабочем сервере кэш лежит в Redis: значения там сериализуются,
    // а `cache.serializable_classes` запрещает восстанавливать из них классы.
    // Положенный объектом ответ читался бы обратно неполным классом, и каждый
    // повторный поиск уходил бы к провайдеру заново.
    Config::set('cache.stores.array.serialize', true);
    Cache::purge('array');
    app()->forgetInstance('cache.store');

    Http::fake(['pixabay.test/*' => fn (): PromiseInterface => Http::response(pixabaySearchBody([pixabayHit()]))]);

    $user = stockUser();

    foreach (range(start: 1, end: 2) as $ignored) {
        $this->actingAs($user)
            ->getJson(route('image-editor.stock-images.index', ['type' => 'photo', 'query' => 'йога']))
            ->assertOk()
            ->assertJsonCount(count: 1, key: 'images')
            ->assertJsonPath('images.0.authorName', 'Аня');
    }

    Http::assertSentCount(1);
});

test('исчерпанное окно частоты отвечает отказом словами', function (): void {
    Config::set('pixabay.rate.limit', 1);
    Config::set('pixabay.rate.wait_budget', 0);

    Http::fake(['pixabay.test/*' => fn (): PromiseInterface => Http::response(pixabaySearchBody([pixabayHit()]))]);

    $user = stockUser();

    $this->actingAs($user)
        ->getJson(route('image-editor.stock-images.index', ['type' => 'photo', 'query' => 'кот']))
        ->assertOk();

    $this->actingAs($user)
        ->getJson(route('image-editor.stock-images.index', ['type' => 'photo', 'query' => 'собака']))
        ->assertOk()
        ->assertJsonCount(count: 0, key: 'images')
        ->assertJsonPath('refusalMessage', 'Сейчас слишком много запросов к Pixabay. Повторите через несколько секунд.');

    Http::assertSentCount(1);
});

test('ответ стока о превышении частоты закрывает окно для остальных запросов', function (): void {
    Http::fake([
        'pixabay.test/*' => fn (): PromiseInterface => Http::response(body: '', status: 429, headers: ['X-RateLimit-Reset' => '42']),
    ]);

    $user = stockUser();

    $this->actingAs($user)
        ->getJson(route('image-editor.stock-images.index', ['type' => 'photo', 'query' => 'кот']))
        ->assertOk()
        ->assertJsonPath('refusalMessage', 'Сейчас слишком много запросов к Pixabay. Повторите через несколько секунд.');

    $this->actingAs($user)
        ->getJson(route('image-editor.stock-images.index', ['type' => 'photo', 'query' => 'собака']))
        ->assertOk()
        ->assertJsonPath('refusalMessage', 'Сейчас слишком много запросов к Pixabay. Повторите через несколько секунд.');

    Http::assertSentCount(1);
});

test('недоступность стока объясняется словами', function (): void {
    Http::fake(['pixabay.test/*' => fn (): PromiseInterface => Http::response(body: '', status: 500)]);

    $this->actingAs(stockUser())
        ->getJson(route('image-editor.stock-images.index', ['type' => 'photo', 'query' => 'кот']))
        ->assertOk()
        ->assertJsonCount(count: 0, key: 'images')
        ->assertJsonPath('refusalMessage', 'Pixabay не отвечает. Попробуйте позже.');
});

test('запрос выдачи уходит через прокси, когда он задан, и напрямую, когда не задан', function (
    string $proxy,
    ?string $expected,
): void {
    Config::set('pixabay.proxy', $proxy);

    $options = [];

    Http::fake(function (Request $request, array $sent) use (&$options): PromiseInterface {
        $options = $sent;

        return Http::response(pixabaySearchBody([pixabayHit()]));
    });

    $this->actingAs(stockUser())
        ->getJson(route('image-editor.stock-images.index', ['type' => 'photo', 'query' => 'кот']))
        ->assertOk();

    expect($options['proxy'] ?? null)->toBe($expected);
})->with([
    'через прокси' => ['http://proxy.test:4888', 'http://proxy.test:4888'],
    'напрямую' => ['', null],
]);

test('строка поиска не выходит за предел длины', function (): void {
    Http::fake();

    $this->actingAs(stockUser())
        ->getJson(route('image-editor.stock-images.index', [
            'type' => 'photo',
            'query' => str_repeat(string: 'а', times: 101),
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('query');

    Http::assertNothingSent();
});

test('добавление картинки кладёт её в галерею с источником и автором', function (): void {
    // Подмена по адресу файла объявляется первой: шаблон адреса API
    // перехватил бы и её — Laravel сверяет адрес с ведущей звёздочкой.
    Http::fake([
        'cdn.pixabay.test/*' => fn (): PromiseInterface => Http::response(pixabayFileBody()),
        'pixabay.test/*' => fn (): PromiseInterface => Http::response(pixabaySearchBody([pixabayHit(id: 777, author: 'Пётр')])),
    ]);

    $user = stockUser();

    $response = $this->actingAs($user)
        ->postJson(route('image-editor.gallery-images.from-stock'), ['imageId' => 777])
        ->assertCreated()
        ->assertJsonPath('isUploaded', true)
        ->assertJsonPath('image.width', 800)
        ->assertJsonPath('image.height', 600)
        ->assertJsonPath('usedCount', 1)
        ->assertJsonPath('limit', User::MAX_GALLERY_IMAGES);

    $media = Media::query()->findOrFail($response->json('image.id'));

    expect($media->collection_name)->toBe(User::GALLERY_COLLECTION)
        ->and($media->model_id)->toBe($user->id)
        ->and($media->getCustomProperty(User::GALLERY_SOURCE_URL_PROPERTY))
        ->toBe('https://pixabay.test/photos/kot-777/')
        ->and($media->getCustomProperty(User::GALLERY_AUTHOR_PROPERTY))->toBe('Пётр');

    Storage::disk('s3')->assertExists($media->uuid.'/'.$media->file_name);

    Http::assertSent(fn (Request $request): bool => str_contains(haystack: $request->url(), needle: 'id=777'));
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://cdn.pixabay.test/photo/777_1280.jpg');
})->skip(fn (): bool => ! extension_loaded('gd'), 'Уменьшение картинки требует расширения GD.');

test('исчезнувшая у стока картинка отвечает отказом словами', function (): void {
    Http::fake(['pixabay.test/*' => fn (): PromiseInterface => Http::response(pixabaySearchBody(hits: [], totalHits: 0))]);

    $user = stockUser();

    $this->actingAs($user)
        ->postJson(route('image-editor.gallery-images.from-stock'), ['imageId' => 404404])
        ->assertOk()
        ->assertJsonPath('isUploaded', false)
        ->assertJsonPath('image', null)
        ->assertJsonPath('refusalMessage', 'Картинка больше не доступна на Pixabay.');

    expect($user->galleryImagesCount())->toBe(0);
});

test('временные ошибки скачивания незаметно повторяются до успешной пятой попытки', function (): void {
    Http::fake([
        'cdn.pixabay.test/*' => Http::sequence()
            ->pushStatus(429)
            ->pushStatus(503)
            ->pushStatus(429)
            ->pushStatus(502)
            ->push(pixabayFileBody()),
        'pixabay.test/*' => Http::response(pixabaySearchBody([pixabayHit()])),
    ]);
    $user = stockUser();

    $this->actingAs($user)
        ->postJson(route('image-editor.gallery-images.from-stock'), ['imageId' => 101])
        ->assertCreated()
        ->assertJsonPath('isUploaded', true)
        ->assertJsonPath('usedCount', 1);

    expect($user->galleryImagesCount())->toBe(1);
    Http::assertSentCount(6);
});

test('скачивание останавливается после пяти отказов или сразу при постоянной ошибке', function (int $status, int $attempts): void {
    Http::fake([
        'cdn.pixabay.test/*' => Http::response('unavailable', $status),
        'pixabay.test/*' => Http::response(pixabaySearchBody([pixabayHit()])),
    ]);
    $user = stockUser();

    $this->actingAs($user)
        ->postJson(route('image-editor.gallery-images.from-stock'), ['imageId' => 101])
        ->assertOk()
        ->assertJsonPath('isUploaded', false)
        ->assertJsonPath('refusalMessage', 'Pixabay не отвечает. Попробуйте позже.');

    expect($user->galleryImagesCount())->toBe(0);
    Http::assertSentCount($attempts + 1);
})->with([[429, 5], [503, 5], [404, 1], [403, 1]]);

test('долгий Retry-After не нарушается и не удерживает обработчик сверх бюджета', function (): void {
    Http::fake([
        'cdn.pixabay.test/*' => Http::response('', 429, ['Retry-After' => '120']),
        'pixabay.test/*' => Http::response(pixabaySearchBody([pixabayHit()])),
    ]);

    $this->actingAs(stockUser())
        ->postJson(route('image-editor.gallery-images.from-stock'), ['imageId' => 101])
        ->assertOk()
        ->assertJsonPath('isUploaded', false);

    Http::assertSentCount(2);
    Sleep::assertNeverSlept();
});

test('пауза Pixabay соблюдается перед повторным скачиванием', function (): void {
    Http::fake([
        'cdn.pixabay.test/*' => Http::sequence()->push('', 429, ['Retry-After' => '3'])->push(pixabayFileBody()),
        'pixabay.test/*' => Http::response(pixabaySearchBody([pixabayHit()])),
    ]);

    $this->actingAs(stockUser())
        ->postJson(route('image-editor.gallery-images.from-stock'), ['imageId' => 101])
        ->assertCreated();

    Sleep::assertSlept(fn (CarbonInterval $duration): bool => $duration->totalSeconds === 3.0);
    Http::assertSentCount(3);
});

test('обрыв соединения при скачивании повторяется без записи в галерею', function (): void {
    Http::fake([
        'cdn.pixabay.test/*' => Http::failedConnection(),
        'pixabay.test/*' => Http::response(pixabaySearchBody([pixabayHit()])),
    ]);
    $user = stockUser();

    $this->actingAs($user)
        ->postJson(route('image-editor.gallery-images.from-stock'), ['imageId' => 101])
        ->assertOk()
        ->assertJsonPath('isUploaded', false);

    Sleep::assertSleptTimes(4);
    expect($user->galleryImagesCount())->toBe(0);
});

test('без свободного места в галерее наружу не обращаются вовсе', function (): void {
    Http::fake();

    $user = stockUser();

    foreach (range(start: 1, end: User::MAX_GALLERY_IMAGES) as $number) {
        stockGalleryImage(user: $user, fileName: sprintf('кадр-%d.jpg', $number));
    }

    $this->actingAs($user)
        ->postJson(route('image-editor.gallery-images.from-stock'), ['imageId' => 777])
        ->assertOk()
        ->assertJsonPath('isUploaded', false)
        ->assertJsonPath('usedCount', User::MAX_GALLERY_IMAGES);

    Http::assertNothingSent();
});

<?php

declare(strict_types=1);

use App\Actions\Image\ListUserGalleryImages;
use App\Data\ImageEditor\GalleryImageUploadRequestData;
use App\Enums\QueueName;
use App\Models\ImageGeneration;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function (): void {
    Storage::fake('s3');

    // Превью считает очередь: здесь проверяется сам контур, а конверсию
    // медиатеки выполняет воркер очереди изображений.
    Queue::fake();
});

/**
 * Аккаунт с заполненным профилем.
 */
function galleryUser(): User
{
    return User::factory()->create();
}

/**
 * Картинка в галерее пользователя.
 */
function galleryImage(User $user, string $fileName = 'кадр.jpg', int $width = 40, int $height = 30): Media
{
    return $user->addMedia(UploadedFile::fake()->image($fileName, width: $width, height: $height))
        ->usingName(pathinfo(path: $fileName, flags: PATHINFO_FILENAME))
        ->usingFileName($fileName)
        ->withCustomProperties([
            User::GALLERY_WIDTH_PROPERTY => $width,
            User::GALLERY_HEIGHT_PROPERTY => $height,
        ])
        ->toMediaCollection(User::GALLERY_COLLECTION);
}

/**
 * Файл JPEG с настоящим заголовком объявленных сторон и без данных картинки.
 * Число точек читается именно из заголовка, до распаковки, поэтому проверить
 * потолок можно, не отводя под кадр в 80 миллионов точек сотни мегабайт памяти.
 */
function fakeJpegOfSize(int $width, int $height): UploadedFile
{
    $jpeg = "\xFF\xD8"
        ."\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00"
        ."\xFF\xC0\x00\x11\x08".pack('n', $height).pack('n', $width)
        ."\x03\x01\x11\x00\x02\x11\x01\x03\x11\x01"
        ."\xFF\xD9";

    $path = tempnam(directory: sys_get_temp_dir(), prefix: 'gallery').'.jpg';
    file_put_contents(filename: $path, data: $jpeg);

    return new UploadedFile(path: $path, originalName: 'огромный.jpg', mimeType: 'image/jpeg', error: null, test: true);
}

test('контур галереи недоступен без входа', function (string $method, string $uri): void {
    $this->json(method: $method, uri: $uri)->assertUnauthorized();
})->with([
    'страница галереи' => ['GET', '/app/image-editor/gallery-images'],
    'загрузка картинки' => ['POST', '/app/image-editor/gallery-images'],
    'удаление картинки' => ['DELETE', '/app/image-editor/gallery-images/1'],
]);

test('страница отдаёт только свои картинки, свежие сверху, со счётчиком и пределом', function (): void {
    $user = galleryUser();
    galleryImage(user: $user, fileName: 'первая.jpg');
    galleryImage(user: $user, fileName: 'вторая.jpg');
    galleryImage(user: galleryUser(), fileName: 'чужая.jpg');

    $this->actingAs($user)
        ->getJson(route('image-editor.gallery-images.index'))
        ->assertOk()
        ->assertJsonCount(count: 2, key: 'images')
        ->assertJsonPath('images.0.fileName', 'вторая')
        ->assertJsonPath('images.1.fileName', 'первая')
        ->assertJsonPath('usedCount', 2)
        ->assertJsonPath('limit', User::MAX_GALLERY_IMAGES)
        ->assertJsonPath('nextCursor', null);
});

test('страница режется курсором', function (): void {
    $user = galleryUser();

    foreach (range(start: 1, end: ListUserGalleryImages::PER_PAGE + 1) as $number) {
        galleryImage(user: $user, fileName: sprintf('кадр-%d.jpg', $number));
    }

    $firstPage = $this->actingAs($user)
        ->getJson(route('image-editor.gallery-images.index'))
        ->assertOk()
        ->assertJsonCount(count: ListUserGalleryImages::PER_PAGE, key: 'images');

    expect($firstPage->json('nextCursor'))->toBeString();

    $this->actingAs($user)
        ->getJson(route('image-editor.gallery-images.index', ['cursor' => $firstPage->json('nextCursor')]))
        ->assertOk()
        ->assertJsonCount(count: 1, key: 'images')
        ->assertJsonPath('nextCursor', null);
});

test('результат генерации в галерею не попадает', function (): void {
    $user = galleryUser();
    $generation = ImageGeneration::factory()->succeeded()->create(['user_id' => $user->id]);
    $generation->addMedia(UploadedFile::fake()->image('result.png', width: 64, height: 64))
        ->toMediaCollection(ImageGeneration::RESULT_COLLECTION);

    $this->actingAs($user)
        ->getJson(route('image-editor.gallery-images.index'))
        ->assertOk()
        ->assertJsonCount(count: 0, key: 'images')
        ->assertJsonPath('usedCount', 0);
});

test('загрузка создаёт запись, кладёт файл в хранилище и отвечает адресами и сторонами', function (): void {
    $user = galleryUser();

    $response = $this->actingAs($user)
        ->post(route('image-editor.gallery-images.store'), [
            'file' => UploadedFile::fake()->image('кадр.jpg', width: 800, height: 600),
        ])
        ->assertCreated()
        ->assertJsonPath('isUploaded', true)
        ->assertJsonPath('image.width', 800)
        ->assertJsonPath('image.height', 600)
        ->assertJsonPath('image.fileName', 'кадр')
        ->assertJsonPath('usedCount', 1)
        ->assertJsonPath('limit', User::MAX_GALLERY_IMAGES);

    $media = Media::query()->findOrFail($response->json('image.id'));

    expect($media->collection_name)->toBe(User::GALLERY_COLLECTION)
        ->and($media->model_id)->toBe($user->id)
        ->and($response->json('image.url'))->toBe($media->getUrl());

    Storage::disk('s3')->assertExists($media->uuid.'/'.$media->file_name);

    Queue::assertPushed(
        job: PerformConversionsJob::class,
        callback: fn (PerformConversionsJob $job): bool => $job->queue === QueueName::Images->value,
    );
})->skip(fn (): bool => ! extension_loaded('gd'), 'Уменьшение картинки требует расширения GD.');

test('пока конверсии нет, превью отдаётся самим файлом, а готовая конверсия — своим адресом', function (): void {
    $user = galleryUser();
    $media = galleryImage($user);

    $this->actingAs($user)
        ->getJson(route('image-editor.gallery-images.index'))
        ->assertOk()
        ->assertJsonPath('images.0.previewUrl', $media->getUrl());

    $media->markAsConversionGenerated(User::GALLERY_PREVIEW_CONVERSION);
    $media->save();

    $this->actingAs($user)
        ->getJson(route('image-editor.gallery-images.index'))
        ->assertOk()
        ->assertJsonPath('images.0.previewUrl', $media->refresh()->getUrl(User::GALLERY_PREVIEW_CONVERSION));
});

test('картинка больше потолка хранится уменьшенной с сохранением пропорций', function (): void {
    $user = galleryUser();

    $response = $this->actingAs($user)
        ->post(route('image-editor.gallery-images.store'), [
            'file' => UploadedFile::fake()->image('большая.jpg', width: 5200, height: 2600),
        ])
        ->assertCreated()
        ->assertJsonPath('image.width', User::GALLERY_MAX_SIDE)
        ->assertJsonPath('image.height', intdiv(User::GALLERY_MAX_SIDE, 2));

    $media = Media::query()->findOrFail($response->json('image.id'));
    $stored = getimagesizefromstring(Storage::disk('s3')->get($media->uuid.'/'.$media->file_name));

    expect($stored[0])->toBe(User::GALLERY_MAX_SIDE)
        ->and($stored[1])->toBe(intdiv(User::GALLERY_MAX_SIDE, 2));
})->skip(fn (): bool => ! extension_loaded('gd'), 'Уменьшение картинки требует расширения GD.');

test('картинка меньше потолка хранится как есть и не растягивается', function (): void {
    $user = galleryUser();

    $response = $this->actingAs($user)
        ->post(route('image-editor.gallery-images.store'), [
            'file' => UploadedFile::fake()->image('маленькая.png', width: 320, height: 240),
        ])
        ->assertCreated()
        ->assertJsonPath('image.width', 320)
        ->assertJsonPath('image.height', 240);

    $media = Media::query()->findOrFail($response->json('image.id'));
    $stored = getimagesizefromstring(Storage::disk('s3')->get($media->uuid.'/'.$media->file_name));

    expect($stored[0])->toBe(320)->and($stored[1])->toBe(240);
})->skip(fn (): bool => ! extension_loaded('gd'), 'Уменьшение картинки требует расширения GD.');

test('загрузка при исчерпанном пределе отказывает с причиной и ничего не создаёт', function (): void {
    $user = galleryUser();

    foreach (range(start: 1, end: User::MAX_GALLERY_IMAGES) as $number) {
        galleryImage(user: $user, fileName: sprintf('кадр-%d.jpg', $number));
    }

    $this->actingAs($user)
        ->post(route('image-editor.gallery-images.store'), [
            'file' => UploadedFile::fake()->image('лишняя.jpg', width: 40, height: 30),
        ])
        ->assertOk()
        ->assertJsonPath('isUploaded', false)
        ->assertJsonPath('image', null)
        ->assertJsonPath('usedCount', User::MAX_GALLERY_IMAGES);

    expect($user->galleryImagesCount())->toBe(User::MAX_GALLERY_IMAGES);
});

test('файл сверх правил галереи не принимается', function (Closure $makeFile, string $reasonFragment): void {
    $user = galleryUser();

    $response = $this->actingAs($user)
        ->postJson(route('image-editor.gallery-images.store'), ['file' => $makeFile()])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('file');

    expect($response->json('errors.file.0'))->toContain($reasonFragment)
        ->and($user->galleryImagesCount())->toBe(0);
})->with([
    'неподходящий тип' => [
        fn (): UploadedFile => UploadedFile::fake()->create('документ.pdf', kilobytes: 16, mimeType: 'application/pdf'),
        'jpeg',
    ],
    'тяжелее предельного' => [
        fn (): UploadedFile => UploadedFile::fake()->create(
            name: 'тяжёлая.jpg',
            kilobytes: GalleryImageUploadRequestData::MAX_FILE_KILOBYTES + 1,
            mimeType: 'image/jpeg',
        ),
        'килобайт',
    ],
    'точек сверх потолка' => [
        fn (): UploadedFile => fakeJpegOfSize(width: 10_001, height: 8_001),
        'миллионов точек',
    ],
]);

test('удаление своей картинки уносит запись и файлы', function (): void {
    $user = galleryUser();
    $media = galleryImage($user);
    $path = $media->uuid.'/'.$media->file_name;

    Storage::disk('s3')->assertExists($path);

    $this->actingAs($user)
        ->deleteJson(route('image-editor.gallery-images.destroy', ['media' => $media->id]))
        ->assertNoContent();

    expect(Media::query()->find($media->id))->toBeNull();
    Storage::disk('s3')->assertMissing($path);
});

test('недоступная на удаление запись отвечает как несуществующая', function (string $case): void {
    $user = galleryUser();

    $mediaId = match ($case) {
        'чужая картинка галереи' => galleryImage(galleryUser())->id,
        'файл результата генерации' => ImageGeneration::factory()
            ->succeeded()
            ->create(['user_id' => $user->id])
            ->addMedia(UploadedFile::fake()->image('result.png', width: 64, height: 64))
            ->toMediaCollection(ImageGeneration::RESULT_COLLECTION)
            ->id,
        default => 0,
    };

    $this->actingAs($user)
        ->deleteJson(route('image-editor.gallery-images.destroy', ['media' => $mediaId]))
        ->assertNotFound();

    if ($case !== 'несуществующая запись') {
        expect(Media::query()->find($mediaId))->not->toBeNull();
    }
})->with([
    'чужая картинка галереи',
    'файл результата генерации',
    'несуществующая запись',
]);

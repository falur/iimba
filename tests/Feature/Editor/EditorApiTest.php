<?php

declare(strict_types=1);

use App\Enums\ImageGenerationMode;
use App\Enums\ImageParameter;
use App\Enums\MediaGenerationStatus;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');
    Queue::fake();

    Config::set('fal.key', 'test-key');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');

    Http::preventStrayRequests();
});

/**
 * Готовая генерация пользователя с изображением результата.
 */
function apiGeneration(User $user, int $width = 1024, int $height = 1024): ImageGeneration
{
    $generation = ImageGeneration::factory()->succeeded()->create([
        'user_id' => $user->id,
        'image_model_id' => ImageModel::factory()->create(['name' => 'Быстрая модель']),
        'prompt' => 'Кот в скафандре',
    ]);

    $generation->addMediaFromString(imageBytes(width: $width, height: $height))
        ->usingFileName('result.png')
        ->withCustomProperties([
            ImageGeneration::PIXELS_PROPERTY => $width * $height,
            ImageGeneration::WIDTH_PROPERTY => $width,
            ImageGeneration::HEIGHT_PROPERTY => $height,
        ])
        ->toMediaCollection(ImageGeneration::RESULT_COLLECTION);

    return $generation->refresh();
}

test('контур закрыт от гостя', function (): void {
    $this->getJson(route('editor.image-models', ['mode' => ImageGenerationMode::TextToImage->value]))
        ->assertUnauthorized();

    $this->getJson(route('editor.image-generations.index'))->assertUnauthorized();
    $this->postJson(route('editor.image-generations.store'))->assertUnauthorized();
});

test('перечень моделей отдаёт модели режима с параметрами и примерной ценой', function (): void {
    $user = editorUser();
    ImageModel::factory()->create(['name' => 'Быстрая модель', 'markup_percent' => 100]);

    $response = $this->actingAs($user)
        ->getJson(route('editor.image-models', ['mode' => ImageGenerationMode::TextToImage->value]))
        ->assertOk();

    $model = $response->json('models.0');

    expect($model['name'])->toBe('Быстрая модель')
        ->and($model['estimatedPrice'])->toBeInt()
        ->and($model['maxImages'])->toBeInt()
        ->and($model['parameters'][0]['name'])->toBe(ImageParameter::ImageSize->value)
        ->and($model['parameters'][0]['title'])->toBe(ImageParameter::ImageSize->label())
        ->and($model['parameters'][0]['values'])->toBeArray()
        ->and($model)->not->toHaveKey('markupPercent');
});

test('перечень моделей без режима и с чужим режимом отвечает 422', function (): void {
    $user = editorUser();

    $this->actingAs($user)->getJson(route('editor.image-models'))->assertStatus(422);
    $this->actingAs($user)->getJson(route('editor.image-models', ['mode' => 'чужой']))->assertStatus(422);
});

test('оценка цены отвечает ценой и фактическими сторонами результата', function (): void {
    $user = editorUser();
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);

    $response = $this->actingAs($user)->postJson(route('editor.image-generations.estimate'), [
        'imageModelId' => $imageModel->id,
        'prompt' => 'Кот в скафандре',
        'parameters' => [['name' => ImageParameter::ImageSize->value, 'value' => 'square_hd']],
        'imagesCount' => 2,
    ])->assertOk();

    expect($response->json('estimatedPrice'))->toBeGreaterThan(0)
        ->and($response->json('resultSize.width'))->toBe(1024)
        ->and($response->json('resultSize.height'))->toBe(1024);
});

test('оценка цены отклоняет неверный ввод', function (): void {
    $user = editorUser();

    $this->actingAs($user)->postJson(route('editor.image-generations.estimate'), [
        'imageModelId' => 'не число',
        'prompt' => '',
    ])->assertStatus(422)->assertJsonValidationErrors(['imageModelId', 'prompt']);

    $this->actingAs($user)->postJson(route('editor.image-generations.estimate'), [
        'imageModelId' => 1,
        'prompt' => 'Кот',
        'imagesCount' => 9,
    ])->assertStatus(422)->assertJsonValidationErrors(['imagesCount']);
});

test('запуск создаёт генерацию пользователя и удерживает объявленную цену', function (): void {
    $user = editorUser(balance: 100_000);
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);

    $response = $this->actingAs($user)->postJson(route('editor.image-generations.store'), [
        'imageModelId' => $imageModel->id,
        'prompt' => 'Кот в скафандре',
        'parameters' => [['name' => ImageParameter::ImageSize->value, 'value' => 'square_hd']],
        'imagesCount' => 1,
    ])->assertCreated();

    $generation = ImageGeneration::query()->firstOrFail();

    expect($response->json('isStarted'))->toBeTrue()
        ->and($response->json('generationId'))->toBe($generation->id)
        ->and($response->json('refusalMessage'))->toBeNull()
        ->and($generation->user_id)->toBe($user->id)
        ->and($generation->status)->toBe(MediaGenerationStatus::Queued)
        ->and($generation->held_amount)->toBeGreaterThan(0)
        ->and($user->refresh()->balance)->toBe(100_000);
});

test('отказ по нехватке средств приходит причиной с недостающей суммой', function (): void {
    $user = editorUser(balance: 10);
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);

    $response = $this->actingAs($user)->postJson(route('editor.image-generations.store'), [
        'imageModelId' => $imageModel->id,
        'prompt' => 'Кот в скафандре',
        'parameters' => [['name' => ImageParameter::ImageSize->value, 'value' => 'square_hd']],
        'imagesCount' => 1,
    ])->assertOk();

    expect($response->json('isStarted'))->toBeFalse()
        ->and($response->json('generationId'))->toBeNull()
        ->and($response->json('refusalMessage'))->toContain('Не хватает')
        ->and(ImageGeneration::query()->count())->toBe(0);
});

test('отказ по пределу одновременных генераций называет их число', function (): void {
    $user = editorUser();
    $imageModel = ImageModel::factory()->create();

    ImageGeneration::factory()->count(3)->create([
        'user_id' => $user->id,
        'image_model_id' => $imageModel->id,
    ]);

    $response = $this->actingAs($user)->postJson(route('editor.image-generations.store'), [
        'imageModelId' => $imageModel->id,
        'prompt' => 'Кот в скафандре',
        'parameters' => [['name' => ImageParameter::ImageSize->value, 'value' => 'square_hd']],
        'imagesCount' => 1,
    ])->assertOk();

    expect($response->json('isStarted'))->toBeFalse()
        ->and($response->json('refusalMessage'))->toContain('Одновременно выполняется 3');
});

test('перечень генераций отдаёт только свои готовые записи с адресами и сторонами', function (): void {
    $user = editorUser();
    $stranger = editorUser();

    $mine = apiGeneration(user: $user, width: 1280, height: 720);
    apiGeneration($stranger);
    ImageGeneration::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->getJson(route('editor.image-generations.index'))->assertOk();

    expect($response->json('generations'))->toHaveCount(1)
        ->and($response->json('generations.0.id'))->toBe($mine->id)
        ->and($response->json('generations.0.prompt'))->toBe('Кот в скафандре')
        ->and($response->json('generations.0.modelName'))->toBe('Быстрая модель')
        ->and($response->json('generations.0.statusLabel'))->toBe('Готово')
        ->and($response->json('generations.0.images.0.url'))->toBe($mine->resultImages()->first()?->getUrl())
        ->and($response->json('generations.0.images.0.width'))->toBe(1280)
        ->and($response->json('generations.0.images.0.height'))->toBe(720)
        ->and($response->json('nextCursor'))->toBeNull();
});

test('перечень листается курсором', function (): void {
    $user = editorUser();

    foreach (range(1, 14) as $ignored) {
        apiGeneration($user);
    }

    $first = $this->actingAs($user)->getJson(route('editor.image-generations.index'))->assertOk();

    expect($first->json('generations'))->toHaveCount(12)
        ->and($first->json('nextCursor'))->toBeString();

    $second = $this->actingAs($user)
        ->getJson(route('editor.image-generations.index', ['cursor' => $first->json('nextCursor')]))
        ->assertOk();

    expect($second->json('generations'))->toHaveCount(2)
        ->and($second->json('nextCursor'))->toBeNull()
        ->and($second->json('generations.0.id'))->not->toBe($first->json('generations.0.id'));
});

test('состояние генерации доступно своему аккаунту и скрыто от чужого', function (): void {
    $user = editorUser();
    $stranger = editorUser();
    $generation = apiGeneration($user);

    $response = $this->actingAs($user)
        ->getJson(route('editor.image-generations.show', ['generationId' => $generation->id]))
        ->assertOk();

    expect($response->json('status'))->toBe(MediaGenerationStatus::Succeeded->value)
        ->and($response->json('statusLabel'))->toBe('Готово')
        ->and($response->json('images'))->toHaveCount(1)
        ->and($response->json('failureMessage'))->toBeNull();

    $this->actingAs($stranger)
        ->getJson(route('editor.image-generations.show', ['generationId' => $generation->id]))
        ->assertNotFound();

    $this->actingAs($user)
        ->getJson(route('editor.image-generations.show', ['generationId' => 999_999]))
        ->assertNotFound();
});

test('ошибка генерации приходит причиной отказа', function (): void {
    $user = editorUser();
    $generation = ImageGeneration::factory()->failed()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)
        ->getJson(route('editor.image-generations.show', ['generationId' => $generation->id]))
        ->assertOk();

    expect($response->json('status'))->toBe(MediaGenerationStatus::Failed->value)
        ->and($response->json('failureMessage'))->toBeString()
        ->and($response->json('images'))->toBe([]);
});

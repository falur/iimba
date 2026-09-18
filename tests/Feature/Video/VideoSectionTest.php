<?php

declare(strict_types=1);

use App\Enums\MediaGenerationStatus;
use App\Enums\VideoGenerationMode;
use App\Enums\VideoParameter;
use App\Livewire\Image\Images;
use App\Livewire\Video\Videos;
use App\Models\ImageGeneration;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Models\VideoModel;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    Queue::fake();

    Config::set('fal.key', 'test-key');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('billing.media_hold_lifetime_minutes', 120);

    Http::preventStrayRequests();
});

test('раздел видео открыт только своему аккаунту', function (): void {
    $this->get(route('videos.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());

    // Раздел отложен: содержимое приходит догрузкой, первый ответ отдаёт скелетон.
    expect(deferredPageHtml(route('videos.index')))->toContain('Видео');
});

test('чужая генерация не открывается', function (): void {
    $generation = VideoGeneration::factory()->create();

    $this->actingAs(User::factory()->create());

    loadDeferredPage(route(name: 'videos.show', parameters: ['generation' => $generation->id]))
        ->assertNotFound();
});

test('смена режима начинает форму заново и меняет набор моделей', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);

    $textModel = VideoModel::factory()->create(['sort_order' => 1]);
    $imageModel = VideoModel::factory()->imageToVideo()->create(['sort_order' => 2]);

    Livewire::actingAs($user)
        ->test(Videos::class)
        ->call('selectModel', $textModel->id)
        ->assertSet('videoModelId', $textModel->id)
        ->call('setMode', VideoGenerationMode::ImageToVideo->value)
        ->assertSet('mode', VideoGenerationMode::ImageToVideo->value)
        ->assertSet('videoModelId', null)
        ->assertSet('parameterValues', [])
        ->assertSee($imageModel->displayName());
});

test('выбор модели подставляет параметры и объявляет цену, а смена длительности её пересчитывает', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $videoModel = VideoModel::factory()->create(['markup_percent' => 100]);

    Livewire::actingAs($user)
        ->test(Videos::class)
        ->call('selectModel', $videoModel->id)
        ->assertSet('parameterValues.'.VideoParameter::Duration->value, '5')
        ->assertSee('100,00 ₽')
        ->set('parameterValues.'.VideoParameter::Duration->value, '8')
        ->assertSee('160,00 ₽');
});

test('запуск создаёт генерацию и очищает промпт', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $videoModel = VideoModel::factory()->create(['markup_percent' => 100]);

    Livewire::actingAs($user)
        ->test(Videos::class)
        ->call('selectModel', $videoModel->id)
        ->set('prompt', 'Кот в скафандре летит над городом')
        ->call('startGeneration')
        ->assertHasNoErrors()
        ->assertSet('prompt', '');

    expect(VideoGeneration::query()->where(column: 'user_id', operator: '=', value: $user->id)->count())->toBe(1);
});

test('отказ показывается формулировкой причины с её мерой', function (): void {
    $user = User::factory()->create(['balance' => 1_000]);
    $videoModel = VideoModel::factory()->create(['markup_percent' => 100]);

    Livewire::actingAs($user)
        ->test(Videos::class)
        ->call('selectModel', $videoModel->id)
        ->set('prompt', 'Кот')
        ->call('startGeneration')
        ->assertHasErrors('prompt');

    expect(VideoGeneration::query()->count())->toBe(0);
});

test('режим оживления без исходного файла запуск не даёт', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $videoModel = VideoModel::factory()->imageToVideo()->create(['markup_percent' => 100]);

    Livewire::actingAs($user)
        ->test(Videos::class)
        ->call('setMode', VideoGenerationMode::ImageToVideo->value)
        ->call('selectModel', $videoModel->id)
        ->set('prompt', 'Оживи')
        ->call('startGeneration')
        ->assertHasErrors('prompt');
});

test('готовая генерация отменяется и удаляется из истории', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $queued = VideoGeneration::factory()->for($user)->create();
    $succeeded = VideoGeneration::factory()->for($user)->succeeded()->create();

    Livewire::actingAs($user)
        ->test(Videos::class)
        ->call('cancelGeneration', $queued->id)
        ->call('deleteGeneration', $succeeded->id);

    expect($queued->refresh()->status)->toBe(MediaGenerationStatus::Cancelled)
        ->and(VideoGeneration::query()->whereKey($succeeded->id)->exists())->toBeFalse()
        ->and(VideoGeneration::query()->withTrashed()->whereKey($succeeded->id)->exists())->toBeTrue();
});

test('готовый ролик отправляется на изменение', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $generation = VideoGeneration::factory()->for($user)->succeeded()->create();
    $generation->addMediaFromString('ролик')->usingFileName('result.mp4')->toMediaCollection(VideoGeneration::RESULT_COLLECTION);

    Livewire::actingAs($user)
        ->test(Videos::class)
        ->call('reuseGeneration', $generation->id)
        ->assertSet('mode', VideoGenerationMode::VideoToVideo->value)
        ->assertSet('sourceGenerationId', $generation->id)
        ->assertDispatched('video-source-selected');
});

test('приход из раздела изображений открывает оживление с подставленным результатом', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $image = ImageGeneration::factory()->for($user)->succeeded()->create();
    $image->addMediaFromString(imageBytes(width: 64, height: 64))->usingFileName('result.png')->toMediaCollection(ImageGeneration::RESULT_COLLECTION);

    Livewire::actingAs($user)
        ->test(Images::class)
        ->call('sendToVideo', $image->id)
        ->assertRedirect(route(name: 'videos.index', parameters: ['source' => $image->id]));

    Livewire::actingAs($user)
        ->withQueryParams(['source' => $image->id])
        ->test(Videos::class)
        ->assertSet('mode', VideoGenerationMode::ImageToVideo->value)
        ->assertSet('sourceGenerationId', $image->id)
        ->assertSee('Результат генерации №'.$image->id);
});

test('карточка видео на дашборде ведёт в раздел', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('app'))
        ->assertOk()
        ->assertSee(route('videos.index'));
});

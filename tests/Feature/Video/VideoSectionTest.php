<?php

declare(strict_types=1);

use App\Data\Video\VideoModelParameterData;
use App\Enums\MediaGenerationStatus;
use App\Enums\VideoGenerationMode;
use App\Enums\VideoParameter;
use App\Livewire\Image\Images;
use App\Livewire\Video\Videos;
use App\Models\ImageGeneration;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Models\VideoModel;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Http\UploadedFile;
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

    // Владельца проверяет маршрут, поэтому отказ приходит первым ответом:
    // догрузка отложенной страницы показала бы его уже пустым скелетоном.
    $this->get(route(name: 'videos.show', parameters: ['generation' => $generation->id]))
        ->assertNotFound()
        ->assertDontSee('Страница загружается');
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
        ->assertSet('videoModelId', $imageModel->id)
        ->assertSet('parameterValues.duration', '5')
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
        ->assertSet('prompt', '')
        ->assertDispatched('video-generation-started', generationId: VideoGeneration::query()->firstOrFail()->id)
        ->assertDispatched('ts-ui:toast');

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
        ->assertHasErrors('prompt')
        ->assertNotDispatched('video-generation-started')
        ->assertNotDispatched('ts-ui:toast');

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
        ->assertHasErrors('prompt')
        ->assertNotDispatched('video-generation-started')
        ->assertNotDispatched('ts-ui:toast');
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

test('удаление генерации, названной в адресе, уводит в раздел', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $generation = VideoGeneration::factory()->for($user)->succeeded()->create();

    // Адрес страницы живёт в снимке компонента: оставь его — и следующий
    // запрос Livewire разобрал бы его заново и не нашёл удалённой записи.
    Livewire::actingAs($user)
        ->test(Videos::class, ['generation' => $generation])
        ->assertSet('pathGenerationId', $generation->id)
        ->call('deleteGeneration', $generation->id)
        ->assertRedirect(route('videos.index'));
});

test('удаление из истории раздела никуда не уводит', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $generation = VideoGeneration::factory()->for($user)->succeeded()->create();

    Livewire::actingAs($user)
        ->test(Videos::class)
        ->call('deleteGeneration', $generation->id)
        ->assertNoRedirect();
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

test('первая доступная модель выбрана сразу и смена модели обновляет все параметры', function (): void {
    VideoModel::factory()->inactive()->create(['sort_order' => 0]);
    $second = VideoModel::factory()->create([
        'sort_order' => 20,
        'parameters' => [
            new VideoModelParameterData(name: VideoParameter::Duration, values: ['8', '5']),
            new VideoModelParameterData(name: VideoParameter::AspectRatio, values: ['9:16', '16:9']),
        ],
    ]);
    $first = VideoModel::factory()->create(['sort_order' => 10, 'markup_percent' => 100]);

    Livewire::actingAs(User::factory()->create())->test(Videos::class)
        ->assertSet('videoModelId', $first->id)
        ->assertSet('parameterValues', ['duration' => '5', 'aspect_ratio' => '16:9'])
        ->assertSee('100,00 ₽')
        ->call('selectModel', $second->id)
        ->assertSet('parameterValues', ['duration' => '8', 'aspect_ratio' => '9:16'])
        ->assertDontSee('id="select-clear"', escape: false)
        ->set('parameterValues.duration', '5')
        ->set('prompt', 'Ролик')
        ->assertSet('parameterValues.duration', '5')
        ->call('setMode', VideoGenerationMode::ImageToVideo->value)
        ->assertSet('videoModelId', null)
        ->assertSet('parameterValues', []);
});

test('исходное изображение видно в предпросмотре и его можно убрать', function (): void {
    VideoModel::factory()->imageToVideo()->create();

    Livewire::actingAs(User::factory()->create())->test(Videos::class)
        ->call('setMode', VideoGenerationMode::ImageToVideo->value)
        ->set('sourceFile', UploadedFile::fake()->image('source.png'))
        ->assertHasNoErrors()
        ->assertSee('alt="Выбранное исходное изображение"', escape: false)
        ->call('clearSource')
        ->assertSet('sourceFile', null)
        ->assertSet('sourceGenerationId', null)
        ->assertDontSee('alt="Выбранное исходное изображение"', escape: false);
});

test('ролик из истории отображается в плеере и смена режима очищает источник', function (): void {
    $user = User::factory()->create();
    $model = VideoModel::factory()->videoToVideo()->create();
    $generation = VideoGeneration::factory()->for($user)->succeeded()->create();
    $media = $generation->addMediaFromString('video')->usingFileName('source.mp4')->toMediaCollection(VideoGeneration::RESULT_COLLECTION);

    Livewire::actingAs($user)->test(Videos::class)
        ->call('reuseGeneration', $generation->id)
        ->assertSet('videoModelId', $model->id)
        ->assertSet('sourcePreviewUrl', $media->getUrl())
        ->assertSee('aria-label="Выбранный исходный ролик"', escape: false)
        ->call('setMode', VideoGenerationMode::ImageToVideo->value)
        ->assertSet('sourceGenerationId', null)
        ->assertSet('sourcePreviewUrl', null);
});

test('приход с изображением сохраняет источник и загруженный файл заменяет историю', function (): void {
    $user = User::factory()->create();
    $model = VideoModel::factory()->imageToVideo()->create();
    $generation = ImageGeneration::factory()->for($user)->succeeded()->create();
    $media = $generation->addMediaFromString(imageBytes(width: 64, height: 64))->usingFileName('source.png')->toMediaCollection(ImageGeneration::RESULT_COLLECTION);

    Livewire::actingAs($user)->withQueryParams(['source' => $generation->id])->test(Videos::class)
        ->assertSet('videoModelId', $model->id)
        ->assertSet('sourcePreviewUrl', $media->getUrl())
        ->set('sourceFile', UploadedFile::fake()->image('replacement.png'))
        ->assertSet('sourceGenerationId', null)
        ->assertSeeText('replacement.png');
});

test('чужой источник не раскрывается в предпросмотре', function (): void {
    $generation = VideoGeneration::factory()->succeeded()->create();
    $generation->addMediaFromString('video')->usingFileName('source.mp4')->toMediaCollection(VideoGeneration::RESULT_COLLECTION);

    Livewire::actingAs(User::factory()->create())->test(Videos::class)
        ->call('setMode', VideoGenerationMode::VideoToVideo->value)
        ->call('selectSource', $generation->id)
        ->assertSet('sourcePreviewUrl', null)
        ->assertDontSee('aria-label="Выбранный исходный ролик"', escape: false);
});

test('неподходящий файл не показывается и ошибка очищается вместе с ним', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Videos::class)
        ->call('setMode', VideoGenerationMode::VideoToVideo->value)
        ->set('sourceFile', UploadedFile::fake()->image('not-video.png'))
        ->assertHasErrors('sourceFile')
        ->assertSet('sourcePreviewUrl', null)
        ->call('clearSource')
        ->assertHasNoErrors();
});

test('загруженный ролик отображается в плеере', function (string $extension, string $mimeType): void {
    VideoModel::factory()->videoToVideo()->create();

    $component = Livewire::actingAs(User::factory()->create())->test(Videos::class)
        ->call('setMode', VideoGenerationMode::VideoToVideo->value)
        ->set('sourceFile', UploadedFile::fake()->create(name: 'source.'.$extension, kilobytes: 64, mimeType: $mimeType))
        ->assertHasNoErrors()
        ->assertSee('aria-label="Выбранный исходный ролик"', escape: false);

    expect($component->get('sourcePreviewUrl'))->toContain('/preview-file/');
})->with([
    ['mp4', 'video/mp4'],
    ['webm', 'video/webm'],
]);

test('исходное изображение свыше 20 МБ отклоняется до запуска', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Videos::class)
        ->call('setMode', VideoGenerationMode::ImageToVideo->value)
        ->set('sourceFile', UploadedFile::fake()->image('large.png')->size(20481))
        ->assertHasErrors(['sourceFile' => 'max'])
        ->assertSet('sourcePreviewUrl', null);
});

test('пустой промпт не отправляет подтверждение запуска видео', function (): void {
    VideoModel::factory()->create();

    Livewire::actingAs(User::factory()->create())->test(Videos::class)
        ->call('startGeneration')
        ->assertHasErrors('prompt')
        ->assertNotDispatched('video-generation-started')
        ->assertNotDispatched('ts-ui:toast');
});

test('история видео разбита на страницы и прежние генерации доступны переходом', function (): void {
    $user = User::factory()->create();
    $model = VideoModel::factory()->create();

    VideoGeneration::factory()
        ->count(25)
        ->for($user)
        ->for($model, 'videoModel')
        ->sequence(fn (Sequence $sequence): array => [
            'prompt' => 'Генерация номер '.$sequence->index,
        ])
        ->create();

    $this->actingAs($user);

    Livewire::test(Videos::class)
        ->assertSee('Генерация номер 24')
        ->assertDontSee('Генерация номер 0')
        ->call('gotoPage', 2)
        ->assertSee('Генерация номер 0')
        ->assertDontSee('Генерация номер 24');
});

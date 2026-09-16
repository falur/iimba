<?php

declare(strict_types=1);

use App\Enums\EditorPluginName;
use App\Livewire\Editor\ImageEditor;
use App\Livewire\Image\Images;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\User;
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

    Http::preventStrayRequests();
});

/**
 * Пользователь, прошедший шаг профиля.
 */
function editorUser(int $balance = 100_000): User
{
    return User::factory()->create(['balance' => $balance, 'consent_at' => now()]);
}

/**
 * Готовая генерация пользователя с изображением результата и его сторонами:
 * путь генерации закрыт тестами раздела изображений, здесь важен её результат.
 */
function readyGeneration(User $user, int $width = 1024, int $height = 1024): ImageGeneration
{
    $generation = ImageGeneration::factory()->succeeded()->create([
        'user_id' => $user->id,
        'image_model_id' => ImageModel::factory()->create(['model_code' => 'fal-ai/nano-banana-2']),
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

test('раздел редактора требует входа и открывается своему аккаунту', function (): void {
    $user = editorUser();

    $this->get(route('editor'))->assertRedirect(route('login'));

    $this->actingAs($user)->get(route('editor'))->assertOk()->assertSee('data-editor', escape: false);
});

test('страница отдаёт настройки монтирования с составом плагинов', function (): void {
    $user = editorUser();

    $settings = Livewire::actingAs($user)->test(ImageEditor::class)->instance()->mountSettings();

    expect($settings->sourceImage)->toBeNull()
        ->and($settings->plugins)->toContain(EditorPluginName::Image)
        ->and($settings->plugins)->toContain(EditorPluginName::Text)
        ->and($settings->plugins)->toContain(EditorPluginName::Export)
        ->and($settings->plugins)->toContain(EditorPluginName::Generations);
});

test('своя генерация приходит настройками монтирования с адресом и сторонами', function (): void {
    $user = editorUser();
    $generation = readyGeneration(user: $user, width: 1280, height: 720);
    $image = $generation->resultImages()->first();

    $settings = Livewire::actingAs($user)
        ->withQueryParams(['source' => (string) $generation->id])
        ->test(ImageEditor::class)
        ->assertSet('sourceGenerationId', $generation->id)
        ->instance()
        ->mountSettings();

    expect($settings->sourceImage)->not->toBeNull()
        ->and($settings->sourceImage?->url)->toBe($image?->getUrl())
        ->and($settings->sourceImage?->width)->toBe(1280)
        ->and($settings->sourceImage?->height)->toBe(720);
});

test('чужая и несуществующая генерация в адресе дают 404', function (): void {
    $owner = editorUser();
    $stranger = editorUser();
    $generation = readyGeneration($owner);

    $this->actingAs($stranger)->get(route('editor', ['source' => $generation->id]))->assertNotFound();
    $this->actingAs($stranger)->get(route('editor', ['source' => 999_999]))->assertNotFound();
    $this->actingAs($stranger)->get(route('editor', ['source' => 'чужая']))->assertNotFound();
});

test('своя генерация без результата открывает редактор с пустым холстом', function (): void {
    $user = editorUser();
    $generation = ImageGeneration::factory()->create(['user_id' => $user->id]);

    $settings = Livewire::actingAs($user)
        ->withQueryParams(['source' => (string) $generation->id])
        ->test(ImageEditor::class)
        ->assertSet('sourceGenerationId', $generation->id)
        ->instance()
        ->mountSettings();

    expect($settings->sourceImage)->toBeNull();
});

test('готовая генерация ведёт в редактор действием «Редактировать»', function (): void {
    $user = editorUser();
    $generation = readyGeneration($user);

    Livewire::actingAs($user)->test(Images::class)
        ->call('openGeneration', $generation->id)
        ->assertSeeText('Редактировать')
        ->assertSee(route('editor', ['source' => $generation->id]), escape: false);
});

test('пункт «Редактор» в навигации разделов ведёт на пустой холст', function (): void {
    $user = editorUser();

    $this->actingAs($user)->get(route('images.index'))
        ->assertOk()
        ->assertSeeText('Редактор')
        ->assertSee(route('editor'), escape: false);

    $this->actingAs($user)->get(route('app'))
        ->assertOk()
        ->assertSee(route('editor'), escape: false);
});

test('редактор открывается своим макетом без шапки и подвала', function (): void {
    $user = editorUser();

    $this->actingAs($user)->get(route('editor'))
        ->assertOk()
        ->assertDontSee(route('legal.terms'), escape: false)
        ->assertDontSee(route('transactions'), escape: false);
});

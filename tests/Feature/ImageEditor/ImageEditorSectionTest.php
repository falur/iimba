<?php

declare(strict_types=1);

use App\Enums\ImageEditorPlugin;
use App\Livewire\Image\Images;
use App\Livewire\ImageEditor\ImageEditor;
use App\Models\ImageGeneration;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    Queue::fake();
});

/**
 * Аккаунт с заполненным профилем.
 */
function editorSectionUser(): User
{
    return User::factory()->create(['balance' => 100_000]);
}

/**
 * Готовая генерация с изображением результата заданных сторон.
 */
function editorSourceGeneration(User $user, int $width = 1024, int $height = 768): ImageGeneration
{
    $generation = ImageGeneration::factory()->succeeded()->create(['user_id' => $user->id]);

    $generation->addMedia(UploadedFile::fake()->image('result.png', width: $width, height: $height))
        ->withCustomProperties([
            ImageGeneration::PIXELS_PROPERTY => $width * $height,
            ImageGeneration::WIDTH_PROPERTY => $width,
            ImageGeneration::HEIGHT_PROPERTY => $height,
        ])
        ->toMediaCollection(ImageGeneration::RESULT_COLLECTION);

    return $generation->refresh();
}

test('раздел требует входа', function (): void {
    $this->get(route('image-editor'))->assertRedirect(route('login'));
});

test('раздел открывается отдельным адресом и отдаёт контейнер с составом плагинов', function (): void {
    $response = $this->actingAs(editorSectionUser())
        ->get(route('image-editor'))
        ->assertOk()
        ->assertSee('data-image-editor', escape: false)
        ->assertSee('wire:ignore', escape: false);

    $settings = Livewire::actingAs(editorSectionUser())->test(ImageEditor::class)->instance()->mountSettings();

    expect($settings->plugins)->toBe([
        ImageEditorPlugin::Projects,
        ImageEditorPlugin::CanvasSize,
        ImageEditorPlugin::Layers,
        ImageEditorPlugin::Image,
        ImageEditorPlugin::Text,
        ImageEditorPlugin::Draw,
        ImageEditorPlugin::Export,
        ImageEditorPlugin::Generations,
    ])
        ->and($settings->sourceImage)->toBeNull()
        // Обычный вход именем нового проекта не сопровождается: работу
        // выбирают сами проекты — открывается самая свежая.
        ->and($settings->newProjectName)->toBeNull();

    // Ключа доступа к стоку в тестовом окружении нет, поэтому вкладки стока
    // в составе плагинов тоже нет.
    expect($settings->plugins)->not->toContain(ImageEditorPlugin::Stock);

    // Общая навигация и аккаунт доступны над редактором; подвала нет.
    $response->assertSee(route('chats.index'), escape: false)
        ->assertSee(route('images.index'), escape: false)
        ->assertSee(route('videos.index'), escape: false)
        ->assertSee('Меню аккаунта')
        ->assertDontSee('<footer', escape: false)
        ->assertDontSee(route('contacts'), escape: false);
});

test('вкладка стока появляется только с заданным ключом доступа', function (): void {
    Config::set('pixabay.key', 'test-key');

    $settings = Livewire::actingAs(editorSectionUser())->test(ImageEditor::class)->instance()->mountSettings();

    expect($settings->plugins)->toContain(ImageEditorPlugin::Stock);

    Config::set('pixabay.key', '');

    $withoutKey = Livewire::actingAs(editorSectionUser())->test(ImageEditor::class)->instance()->mountSettings();

    expect($withoutKey->plugins)->not->toContain(ImageEditorPlugin::Stock);
});

test('исходная генерация попадает в настройки монтирования адресом и сторонами', function (): void {
    $user = editorSectionUser();
    $generation = editorSourceGeneration(user: $user, width: 1024, height: 768);

    $settings = Livewire::actingAs($user)
        ->test(ImageEditor::class, ['sourceGenerationId' => $generation->id])
        ->instance()
        ->mountSettings();

    expect($settings->sourceImage?->width)->toBe(1024)
        ->and($settings->sourceImage?->height)->toBe(768)
        ->and($settings->sourceImage?->url)->toBe($generation->resultImages()->first()?->getUrl())
        // Приход из истории заводит проект сразу, и имя ему даёт страница.
        ->and($settings->newProjectName)->toBe(sprintf('Изображение от %s', now()->format('d.m.Y')));

    $this->actingAs($user)
        ->get(route('image-editor', ['source' => $generation->id]))
        ->assertOk()
        ->assertSee($generation->resultImages()->first()?->getUrl(), escape: false);
});

test('чужая и несуществующая исходная генерация одинаково недоступны', function (): void {
    $user = editorSectionUser();
    $foreign = editorSourceGeneration(editorSectionUser());

    $this->actingAs($user)
        ->get(route('image-editor', ['source' => $foreign->id]))
        ->assertNotFound();

    $this->actingAs($user)
        ->get(route('image-editor', ['source' => 999_999]))
        ->assertNotFound();
});

test('своя генерация без готового результата открывает редактор с пустым холстом', function (): void {
    $user = editorSectionUser();
    $pending = ImageGeneration::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->get(route('image-editor', ['source' => $pending->id]))
        ->assertOk();

    $settings = Livewire::actingAs($user)
        ->test(ImageEditor::class, ['sourceGenerationId' => $pending->id])
        ->instance()
        ->mountSettings();

    expect($settings->sourceImage)->toBeNull()
        ->and($settings->newProjectName)->toBeNull();
});

test('готовая генерация ведёт в редактор из истории и из деталей', function (): void {
    $user = editorSectionUser();
    $generation = editorSourceGeneration($user);
    $editorUrl = route('image-editor', ['source' => $generation->id]);

    Livewire::actingAs($user)->test(Images::class)
        ->assertSee($editorUrl, escape: false)
        ->call('openGeneration', $generation->id)
        ->assertSee($editorUrl, escape: false);
});

test('незавершённая генерация в редактор не зовёт', function (): void {
    $user = editorSectionUser();
    $pending = ImageGeneration::factory()->create(['user_id' => $user->id]);

    Livewire::actingAs($user)->test(Images::class)
        ->assertDontSee(route('image-editor', ['source' => $pending->id]), escape: false);
});

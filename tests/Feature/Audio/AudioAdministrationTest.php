<?php

declare(strict_types=1);

use App\Enums\AudioVoicePreviewState;
use App\Enums\Permission;
use App\Filament\Resources\AudioGenerations\AudioGenerationResource;
use App\Filament\Resources\AudioGenerations\Pages\ListAudioGenerations;
use App\Filament\Resources\AudioGenerations\Pages\ViewAudioGeneration;
use App\Filament\Resources\AudioModels\AudioModelResource;
use App\Filament\Resources\AudioModels\Pages\EditAudioModel;
use App\Filament\Resources\AudioModels\Pages\ListAudioModels;
use App\Filament\Resources\AudioVoices\AudioVoiceResource;
use App\Filament\Resources\AudioVoices\Pages\EditAudioVoice;
use App\Filament\Resources\AudioVoices\Pages\ListAudioVoices;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();

    Storage::fake('s3');
});

/**
 * Аккаунт, которому разрешён только просмотр каталога аудио.
 */
function audioModelViewer(): User
{
    return givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::AudioModelsViewAny,
        Permission::AudioModelsView,
    );
}

/**
 * Аккаунт, которому разрешён просмотр справочника голосов.
 */
function audioVoiceViewer(): User
{
    return givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::AudioVoicesViewAny,
        Permission::AudioVoicesView,
    );
}

/**
 * Аккаунт, которому разрешён просмотр генераций аудио.
 */
function audioGenerationViewer(): User
{
    return givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::AudioGenerationsViewAny,
        Permission::AudioGenerationsView,
    );
}

test('перечень прав содержит права разделов аудио', function (): void {
    expect(Permission::names())
        ->toContain('audio_models.view_any')
        ->toContain('audio_models.view')
        ->toContain('audio_models.update')
        ->toContain('audio_voices.view_any')
        ->toContain('audio_voices.view')
        ->toContain('audio_voices.update')
        ->toContain('audio_generations.view_any')
        ->toContain('audio_generations.view');
});

test('каталог аудио открывается обладателю права его просмотра', function (): void {
    $this->actingAs(audioModelViewer())
        ->get(AudioModelResource::getUrl('index'))
        ->assertOk();

    expect(AudioModelResource::canAccess())->toBeTrue();
});

test('разделы аудио закрыты от аккаунта без прав на них', function (string $resource): void {
    $stranger = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($stranger)
        ->get($resource::getUrl('index'))
        ->assertForbidden();
})->with([
    'модели' => [AudioModelResource::class],
    'голоса' => [AudioVoiceResource::class],
    'генерации' => [AudioGenerationResource::class],
]);

test('каталог аудио показывает вид, единицу и состояние у провайдера', function (): void {
    $model = AudioModel::factory()->music()->create(['model_code' => 'fal-ai/music-test']);

    Livewire::actingAs(audioModelViewer())
        ->test(ListAudioModels::class)
        ->assertCanSeeTableRecords([$model])
        ->assertSeeText('fal-ai/music-test')
        ->assertSeeText('Музыка')
        ->assertSeeText('Доступна');
});

test('администратор правит активность, наценку, название и порядок модели', function (): void {
    $model = AudioModel::factory()->create();

    Livewire::actingAs(administrator())
        ->test(EditAudioModel::class, ['record' => $model->getRouteKey()])
        ->fillForm([
            'is_active' => true,
            'markup_percent' => 150,
            'name' => 'Наш голосок',
            'description' => 'Наше описание',
            'sort_order' => 7,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $model->refresh();

    expect($model->is_active)->toBeTrue()
        ->and($model->markup_percent)->toBe(150)
        ->and($model->name)->toBe('Наш голосок')
        ->and($model->sort_order)->toBe(7);
});

test('карточка модели расшифровки объясняет устройство её входа', function (): void {
    $model = AudioModel::factory()->transcription()->create();

    Livewire::actingAs(administrator())
        ->test(EditAudioModel::class, ['record' => $model->getRouteKey()])
        ->assertFormSet([
            // Прочерк отличает «этому виду поле не нужно» от «синхронизация
            // значения не получила»: основного текста у расшифровки нет.
            'prompt_field' => '—',
            'source_file_field' => 'audio_url',
            'duration_source' => 'загруженная запись',
        ]);
});

test('карточка модели показывает обязательность основного текста и текста песни', function (): void {
    $music = AudioModel::factory()->music()->create([
        'requires_lyrics' => true,
        'requires_prompt' => true,
    ]);
    $speech = AudioModel::factory()->create();

    $administrator = administrator();

    Livewire::actingAs($administrator)
        ->test(EditAudioModel::class, ['record' => $music->getRouteKey()])
        ->assertFormSet(['requires_prompt' => true, 'requires_lyrics' => true]);

    Livewire::actingAs($administrator)
        ->test(EditAudioModel::class, ['record' => $speech->getRouteKey()])
        ->assertFormSet(['requires_prompt' => false, 'requires_lyrics' => false]);
});

test('модель аудио не создаётся и не удаляется из панели', function (): void {
    $administrator = administrator();
    $model = AudioModel::factory()->create();

    expect($administrator->can(abilities: 'create', arguments: AudioModel::class))->toBeFalse()
        ->and($administrator->can(abilities: 'delete', arguments: $model))->toBeFalse()
        ->and(array_keys(AudioModelResource::getPages()))->toBe(['index', 'edit']);
});

test('справочник голосов показывает модель, язык, источник и состояние образца', function (): void {
    $model = AudioModel::factory()->create(['model_code' => 'fal-ai/tts-test']);
    $voice = AudioVoice::factory()->for($model, 'audioModel')->withoutPreview()->create(['voice_id' => 'ru-RU-Alena']);

    Livewire::actingAs(audioVoiceViewer())
        ->test(ListAudioVoices::class)
        ->assertCanSeeTableRecords([$voice])
        ->assertSeeText('fal-ai/tts-test')
        ->assertSeeText('ru-RU-Alena')
        ->assertSeeText('RU')
        ->assertSeeText('Схема модели')
        ->assertSeeText('Ожидается');
});

test('администратор правит имя, активность и порядок голоса', function (): void {
    $voice = AudioVoice::factory()->create();

    Livewire::actingAs(administrator())
        ->test(EditAudioVoice::class, ['record' => $voice->getRouteKey()])
        ->fillForm([
            'name' => 'Алёна',
            'is_active' => false,
            'sort_order' => 5,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $voice->refresh();

    expect($voice->name)->toBe('Алёна')
        ->and($voice->is_active)->toBeFalse()
        ->and($voice->sort_order)->toBe(5);
});

test('голос не создаётся и не удаляется из панели', function (): void {
    $administrator = administrator();
    $voice = AudioVoice::factory()->create();

    expect($administrator->can(abilities: 'create', arguments: AudioVoice::class))->toBeFalse()
        ->and($administrator->can(abilities: 'delete', arguments: $voice))->toBeFalse()
        ->and(array_keys(AudioVoiceResource::getPages()))->toBe(['index', 'edit']);
});

test('неподдержанный голос виден администратору своим состоянием', function (): void {
    $voice = AudioVoice::factory()->unsupported()->create();

    Livewire::actingAs(audioVoiceViewer())
        ->test(ListAudioVoices::class)
        ->assertCanSeeTableRecords([$voice])
        ->assertSeeText(AudioVoicePreviewState::Unsupported->label());
});

test('список генераций аудио показывает вид, статус и деньги', function (): void {
    $generation = AudioGeneration::factory()->succeeded()->create();

    Livewire::actingAs(audioGenerationViewer())
        ->test(ListAudioGenerations::class)
        ->assertCanSeeTableRecords([$generation])
        ->assertSeeText('Озвучка')
        ->assertSeeText('Готово');
});

test('карточка генерации показывает текст, голос и расхождение сверки', function (): void {
    $generation = AudioGeneration::factory()->succeeded()->reconciled(15_00)->create([
        'prompt' => 'Проверка озвучки',
        'markup_percent' => 100,
        'charged_amount' => 20_00,
    ]);

    Livewire::actingAs(audioGenerationViewer())
        ->test(ViewAudioGeneration::class, ['record' => $generation->getRouteKey()])
        ->assertSeeText('Проверка озвучки')
        ->assertSeeText($generation->audioVoice?->displayName() ?? '')
        ->assertSeeText('+10,00 ₽');
});

test('удалённая пользователем генерация остаётся видимой администратору', function (): void {
    $generation = AudioGeneration::factory()->succeeded()->create();
    $generation->delete();

    Livewire::actingAs(audioGenerationViewer())
        ->test(ListAudioGenerations::class)
        ->assertCanSeeTableRecords([$generation]);
});

test('фильтр расхождения оставляет только разошедшиеся со счётом генерации', function (): void {
    $matching = AudioGeneration::factory()->succeeded()->reconciled(10_00)->create([
        'markup_percent' => 100,
        'charged_amount' => 20_00,
    ]);

    $diverged = AudioGeneration::factory()->succeeded()->reconciled(15_00)->create([
        'markup_percent' => 100,
        'charged_amount' => 20_00,
    ]);

    Livewire::actingAs(audioGenerationViewer())
        ->test(ListAudioGenerations::class)
        ->filterTable('difference')
        ->assertCanSeeTableRecords([$diverged])
        ->assertCanNotSeeTableRecords([$matching]);
});

test('генерация аудио не создаётся, не меняется и не удаляется из панели', function (): void {
    $administrator = administrator();
    $generation = AudioGeneration::factory()->create();

    expect($administrator->can(abilities: 'create', arguments: AudioGeneration::class))->toBeFalse()
        ->and($administrator->can(abilities: 'update', arguments: $generation))->toBeFalse()
        ->and($administrator->can(abilities: 'delete', arguments: $generation))->toBeFalse()
        ->and(array_keys(AudioGenerationResource::getPages()))->toBe(['index', 'view']);
});

test('разделы аудио стоят в меню панели отдельной группой', function (): void {
    $this->actingAs(administrator());

    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    $labels = [];

    foreach ($panel->getNavigation() as $group) {
        foreach ($group->getItems() as $item) {
            $labels[(string) $group->getLabel()][] = $item->getLabel();
        }
    }

    expect($labels)->toHaveKey('Аудио')
        ->and($labels['Аудио'])->toBe(['Модели аудио', 'Голоса', 'Генерации аудио']);
});

test('пункты меню аудио скрыты от аккаунта без прав на них', function (): void {
    $stranger = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($stranger);

    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    $labels = [];

    foreach ($panel->getNavigation() as $group) {
        foreach ($group->getItems() as $item) {
            $labels[] = $item->getLabel();
        }
    }

    expect($labels)->not->toContain('Модели аудио')
        ->and($labels)->not->toContain('Голоса')
        ->and($labels)->not->toContain('Генерации аудио');
});

test('карточка расшифровки показывает текст вместо файла результата', function (): void {
    $generation = AudioGeneration::factory()->transcription()->succeeded()->create([
        'transcript' => 'Здравствуйте, это расшифровка.',
    ]);

    Livewire::actingAs(audioGenerationViewer())
        ->test(ViewAudioGeneration::class, ['record' => $generation->getRouteKey()])
        ->assertSeeText('Текст из записи')
        ->assertSeeText('Здравствуйте, это расшифровка.')
        ->assertSeeText('Исходный файл');
});

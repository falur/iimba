<?php

declare(strict_types=1);

use App\Enums\AudioKind;
use App\Enums\MediaGenerationStatus;
use App\Livewire\Audio\Audios;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\AudioVoice;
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
    Config::set('billing.media_hold_lifetime_minutes', 120);

    Http::preventStrayRequests();
});

/**
 * Модель озвучки с голосом, готовая к выбору в форме.
 */
function sectionSpeechVoice(int $unitPrice = 1_000_000): AudioVoice
{
    $model = AudioModel::factory()->create(['markup_percent' => 100, 'provider_unit_price' => $unitPrice]);

    return AudioVoice::factory()->for($model, 'audioModel')->create(['voice_id' => 'ru-RU-Alena']);
}

test('раздел аудио открыт только своему аккаунту', function (): void {
    $this->get(route('audio.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());

    // Раздел отложен: содержимое приходит догрузкой, первый ответ отдаёт скелетон.
    expect(deferredPageHtml(route('audio.index')))->toContain('Аудио');
});

test('чужая генерация не открывается', function (): void {
    $generation = AudioGeneration::factory()->create();

    $this->actingAs(User::factory()->create());

    loadDeferredPage(route(name: 'audio.show', parameters: ['generation' => $generation->id]))
        ->assertNotFound();
});

test('своя генерация открывается со своими деталями', function (): void {
    $user = User::factory()->create();
    $generation = AudioGeneration::factory()->for($user)->create(['prompt' => 'Проверка озвучки']);

    Livewire::actingAs($user)
        ->test(Audios::class, ['generation' => $generation])
        ->assertSet('generationId', $generation->id)
        ->assertSet('showGeneration', true)
        ->assertSeeText('Проверка озвучки');
});

test('генерация чужого вида открывает форму на своём виде и своей модели', function (): void {
    $voice = sectionSpeechVoice();
    $music = AudioModel::factory()->music()->create(['provider_unit_price' => 20_000]);

    $user = User::factory()->create();
    $generation = AudioGeneration::factory()->for($user)->for($music, 'audioModel')->create([
        'kind' => AudioKind::Music,
        'audio_voice_id' => null,
    ]);

    Livewire::actingAs($user)
        ->test(Audios::class, ['generation' => $generation])
        ->assertSet('kind', AudioKind::Music->value)
        ->assertSet('audioModelId', $music->id)
        ->assertSet('audioVoiceId', null)
        ->assertSet('audioModelId', fn (?int $audioModelId): bool => $audioModelId !== $voice->audio_model_id);
});

test('форма открывается на озвучке с первой моделью и её голосом', function (): void {
    $voice = sectionSpeechVoice();

    Livewire::actingAs(User::factory()->create())
        ->test(Audios::class)
        ->assertSet('kind', AudioKind::Speech->value)
        ->assertSet('audioModelId', $voice->audio_model_id)
        ->assertSet('audioVoiceId', $voice->id)
        ->assertSet('durationSeconds', null);
});

test('смена вида начинает форму заново и меняет набор моделей', function (): void {
    $voice = sectionSpeechVoice();
    $music = AudioModel::factory()->music()->create(['provider_unit_price' => 20_000]);

    Livewire::actingAs(User::factory()->create())
        ->test(Audios::class)
        ->assertSet('audioModelId', $voice->audio_model_id)
        ->call('setKind', AudioKind::Music->value)
        ->assertSet('kind', AudioKind::Music->value)
        ->assertSet('audioModelId', $music->id)
        ->assertSet('audioVoiceId', null)
        ->assertSet('durationSeconds', 30);
});

test('модели чужого вида в выборе не показываются', function (): void {
    sectionSpeechVoice();
    $music = AudioModel::factory()->music()->create(['provider_unit_price' => 20_000]);

    $component = Livewire::actingAs(User::factory()->create())->test(Audios::class);

    $speechModels = $component->instance()->models();

    expect($speechModels)->toHaveCount(1)
        ->and($speechModels[0]->id)->not->toBe($music->id)
        ->and($speechModels[0]->kind)->toBe(AudioKind::Speech);
});

test('недоступная модель в выборе не показывается', function (): void {
    AudioModel::factory()->inactive()->create();
    AudioModel::factory()->unsupported()->create();
    AudioModel::factory()->withoutProviderPrice()->create();

    $component = Livewire::actingAs(User::factory()->create())->test(Audios::class);

    expect($component->instance()->models())->toBe([]);
});

test('примерная цена пересчитывается при изменении длины текста', function (): void {
    sectionSpeechVoice();

    $component = Livewire::actingAs(User::factory()->create())->test(Audios::class);

    $component->set('prompt', str_repeat('а', 1000));

    expect($component->instance()->estimatedPrice())->toBe(20_00);

    $component->set('prompt', str_repeat('а', 2000));

    expect($component->instance()->estimatedPrice())->toBe(40_00);
});

test('примерная цена пересчитывается при изменении длительности', function (): void {
    AudioModel::factory()->music()->create(['markup_percent' => 100, 'provider_unit_price' => 20_000]);

    $component = Livewire::actingAs(User::factory()->create())->test(Audios::class)
        ->call('setKind', AudioKind::Music->value)
        ->set('prompt', 'Спокойная гитара');

    $component->set('durationSeconds', 30);
    $atThirty = $component->instance()->estimatedPrice();

    $component->set('durationSeconds', 60);
    $atSixty = $component->instance()->estimatedPrice();

    // 30 секунд по 0,2 ₽ за секунду с наценкой 100% — 12 ₽, минута вдвое дороже.
    expect($atThirty)->toBe(12_00)
        ->and($atSixty)->toBe(24_00);
});

test('голоса отбираются по языку, а выбор переходит на первый подходящий', function (): void {
    $voice = sectionSpeechVoice();
    $model = $voice->audioModel;
    $english = AudioVoice::factory()->for($model, 'audioModel')->speaking('en')->create(['sort_order' => 2]);

    $component = Livewire::actingAs(User::factory()->create())->test(Audios::class);

    expect($component->instance()->languages())->toBe(['en', 'ru']);

    $component->set('language', 'en');

    $voices = $component->instance()->voices();

    expect($voices)->toHaveCount(1)
        ->and($voices[0]->id)->toBe($english->id);

    $component->assertSet('audioVoiceId', $english->id);
});

test('неподдержанный провайдером голос в выбор не попадает', function (): void {
    $voice = sectionSpeechVoice();
    AudioVoice::factory()->for($voice->audioModel, 'audioModel')->unsupported()->create();

    $component = Livewire::actingAs(User::factory()->create())->test(Audios::class);

    expect($component->instance()->voices())->toHaveCount(1)
        ->and($component->instance()->voices()[0]->id)->toBe($voice->id);
});

test('запуск из формы создаёт генерацию и очищает текст', function (): void {
    $voice = sectionSpeechVoice();
    $user = User::factory()->create(['balance' => 1_000_000]);

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->set('prompt', 'Здравствуйте, это проверка')
        ->call('startGeneration')
        ->assertHasNoErrors()
        ->assertSet('prompt', '');

    $generation = AudioGeneration::query()->firstOrFail();

    expect($generation->user_id)->toBe($user->id)
        ->and($generation->audio_voice_id)->toBe($voice->id)
        ->and($generation->status)->toBe(MediaGenerationStatus::Queued);
});

test('пустой текст генерацию не запускает', function (): void {
    sectionSpeechVoice();

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->set('prompt', '')
        ->call('startGeneration')
        ->assertHasErrors('prompt');

    expect(AudioGeneration::query()->count())->toBe(0);
});

test('нехватка средств показывает недостающую сумму', function (): void {
    sectionSpeechVoice();

    Livewire::actingAs(User::factory()->create(['balance' => 100]))
        ->test(Audios::class)
        ->set('prompt', str_repeat('а', 1000))
        ->call('startGeneration')
        ->assertHasErrors('prompt');

    expect(AudioGeneration::query()->count())->toBe(0);
});

test('исчерпанный предел одновременных генераций объясняется пользователю', function (): void {
    sectionSpeechVoice();
    $user = User::factory()->create(['balance' => 1_000_000]);
    AudioGeneration::factory()->for($user)->count(3)->create();

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->set('prompt', 'Текст')
        ->call('startGeneration')
        ->assertHasErrors('prompt');

    expect(AudioGeneration::query()->count())->toBe(3);
});

test('текст длиннее предела модели объясняется пользователю', function (): void {
    $voice = sectionSpeechVoice();
    $model = $voice->audioModel;
    $model->max_prompt_characters = 100;
    $model->save();

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->set('prompt', str_repeat('а', 101))
        ->call('startGeneration')
        ->assertHasErrors('prompt');

    expect(AudioGeneration::query()->count())->toBe(0);
});

test('модель без объявленного предела принимает текст любой длины', function (): void {
    $voice = sectionSpeechVoice(100);
    $model = $voice->audioModel;
    $model->max_prompt_characters = null;
    $model->save();

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->set('prompt', str_repeat('а', 20_001))
        ->call('startGeneration')
        ->assertHasNoErrors();

    expect(AudioGeneration::query()->count())->toBe(1);
});

test('длительность вне границ модели объясняется на своём поле', function (): void {
    $music = AudioModel::factory()->music()->create(['provider_unit_price' => 20_000]);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::Music->value)
        ->set('prompt', 'Спокойная гитара')
        ->set('durationSeconds', (int) $music->duration_max + 1)
        ->call('startGeneration')
        ->assertHasErrors(['durationSeconds' => 'max'])
        ->assertHasNoErrors('prompt');

    expect(AudioGeneration::query()->count())->toBe(0);
});

test('смена модели снимает ошибку длительности прежней модели', function (): void {
    AudioModel::factory()->soundEffect()->create(['provider_unit_price' => 20_000, 'sort_order' => 0]);
    $wider = AudioModel::factory()->soundEffect()->create([
        'provider_unit_price' => 20_000,
        'sort_order' => 1,
        'duration_max' => 300,
    ]);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::SoundEffect->value)
        ->set('durationSeconds', 50)
        ->assertHasErrors('durationSeconds')
        ->call('selectModel', $wider->id)
        ->assertSet('durationSeconds', 30)
        ->assertHasNoErrors('durationSeconds');
});

test('пустая длительность у предлагающей её модели генерацию не запускает', function (): void {
    AudioModel::factory()->music()->create(['provider_unit_price' => 20_000]);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::Music->value)
        ->set('prompt', 'Спокойная гитара')
        ->set('durationSeconds', null)
        ->call('startGeneration')
        ->assertHasErrors(['durationSeconds' => 'required']);

    expect(AudioGeneration::query()->count())->toBe(0);
});

test('история показывает генерации только своего аккаунта, свежие сверху', function (): void {
    $user = User::factory()->create();
    $older = AudioGeneration::factory()->for($user)->create();
    $newer = AudioGeneration::factory()->for($user)->create();
    AudioGeneration::factory()->create();

    $generations = Livewire::actingAs($user)->test(Audios::class)->instance()->generations();

    expect($generations->pluck('id')->all())->toBe([$newer->id, $older->id]);
});

test('страница опрашивает состояние, пока есть незавершённые генерации', function (): void {
    $user = User::factory()->create();

    $component = Livewire::actingAs($user)->test(Audios::class);

    expect($component->instance()->hasPendingGenerations())->toBeFalse();

    AudioGeneration::factory()->for($user)->create();

    $fresh = Livewire::actingAs($user)->test(Audios::class);

    expect($fresh->instance()->hasPendingGenerations())->toBeTrue();
});

test('генерацию в очереди можно отменить из истории', function (): void {
    $user = User::factory()->create();
    $generation = AudioGeneration::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('cancelGeneration', $generation->id);

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Cancelled);
});

test('генерацию можно удалить из истории', function (): void {
    $user = User::factory()->create();
    $generation = AudioGeneration::factory()->for($user)->succeeded()->create();

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('deleteGeneration', $generation->id)
        ->assertSet('showGeneration', false);

    expect(AudioGeneration::query()->whereKey($generation->id)->exists())->toBeFalse()
        ->and(AudioGeneration::withTrashed()->whereKey($generation->id)->exists())->toBeTrue();
});

test('действие над чужой генерацией отвечает отказом', function (string $action): void {
    $generation = AudioGeneration::factory()->create();

    Livewire::actingAs(User::factory()->create())
        ->test(Audios::class)
        ->call($action, $generation->id)
        ->assertNotFound();
})->with(['openGeneration', 'cancelGeneration', 'deleteGeneration']);

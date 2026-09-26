<?php

declare(strict_types=1);

use App\Enums\AudioKind;
use App\Enums\MediaGenerationStatus;
use App\Livewire\Audio\Audios;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Http\Testing\File as TestingFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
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

    // Владельца проверяет маршрут, поэтому отказ приходит первым ответом:
    // догрузка отложенной страницы показала бы его уже пустым скелетоном.
    $this->get(route(name: 'audio.show', parameters: ['generation' => $generation->id]))
        ->assertNotFound()
        ->assertDontSee('Страница загружается');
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
        ->assertSet('durationSeconds', null)
        ->assertSeeHtml('href="#audio-gallery"')
        ->assertSeeHtml('x-ref="generationHistory"');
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

test('отказ по пустому тексту называет поле так, как оно подписано в форме', function (
    AudioKind $kind,
    string $message,
): void {
    match ($kind) {
        AudioKind::Music => AudioModel::factory()->music()->create(),
        AudioKind::VideoSound => AudioModel::factory()->videoSound()->create(['requires_prompt' => true]),
        default => sectionSpeechVoice(),
    };

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', $kind->value)
        ->set('prompt', '')
        ->call('startGeneration')
        ->assertHasErrors(['prompt' => 'required'])
        ->assertSeeText($message);

    expect(AudioGeneration::query()->count())->toBe(0);
})->with([
    'озвучка' => [AudioKind::Speech, 'Поле текст для озвучки обязательно для заполнения.'],
    'музыка' => [AudioKind::Music, 'Поле описание звучания обязательно для заполнения.'],
    'звук к видео' => [AudioKind::VideoSound, 'Поле подсказка к звуку обязательно для заполнения.'],
]);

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

test('удаление генерации, названной в адресе, уводит в раздел', function (): void {
    $user = User::factory()->create();
    $generation = AudioGeneration::factory()->for($user)->succeeded()->create();

    // Адрес страницы живёт в снимке компонента: оставь его — и следующий
    // запрос Livewire разобрал бы его заново и не нашёл удалённой записи.
    Livewire::actingAs($user)
        ->test(Audios::class, ['generation' => $generation])
        ->assertSet('pathGenerationId', $generation->id)
        ->call('deleteGeneration', $generation->id)
        ->assertSet('showGeneration', false)
        ->assertRedirect(route('audio.index'));
});

test('удаление другой генерации со страницы генерации из раздела не уводит', function (): void {
    $user = User::factory()->create();
    $opened = AudioGeneration::factory()->for($user)->succeeded()->create();
    $other = AudioGeneration::factory()->for($user)->succeeded()->create();

    Livewire::actingAs($user)
        ->test(Audios::class, ['generation' => $opened])
        ->call('deleteGeneration', $other->id)
        ->assertNoRedirect();
});

test('удаление из истории раздела никуда не уводит', function (): void {
    $user = User::factory()->create();
    $generation = AudioGeneration::factory()->for($user)->succeeded()->create();

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->assertSet('pathGenerationId', null)
        ->call('deleteGeneration', $generation->id)
        ->assertNoRedirect();
});

test('счётчик знаков склоняет слово по числу', function (int $characters, string $counter): void {
    $voice = sectionSpeechVoice();
    $voice->audioModel->max_prompt_characters = null;
    $voice->audioModel->save();

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->set('prompt', str_repeat(string: 'а', times: $characters))
        ->assertSeeText($counter);
})->with([
    'один знак' => [1, '1 знак'],
    'два знака' => [2, '2 знака'],
    'пять знаков' => [5, '5 знаков'],
    'двадцать один знак' => [21, '21 знак'],
    'сто одиннадцать знаков' => [111, '111 знаков'],
]);

test('счётчик знаков с пределом склоняет слово по самому пределу', function (): void {
    $voice = sectionSpeechVoice();
    $voice->audioModel->max_prompt_characters = 502;
    $voice->audioModel->save();

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->set('prompt', 'а')
        ->assertSeeText('1/502 знака');
});

test('действие над чужой генерацией отвечает отказом', function (string $action): void {
    $generation = AudioGeneration::factory()->create();

    Livewire::actingAs(User::factory()->create())
        ->test(Audios::class)
        ->call($action, $generation->id)
        ->assertNotFound();
})->with(['openGeneration', 'cancelGeneration', 'deleteGeneration']);

/**
 * Настоящая запись заданной длительности. Содержимое настоящее: длительность
 * читает тот же `ffprobe`, и подделать её именем файла нельзя. Форму Livewire
 * принимает только файл тестовой фабрики, поэтому содержимое перекладывается
 * в него.
 */
function sectionTranscriptionUpload(int $seconds = 90): TestingFile
{
    $path = sys_get_temp_dir().'/section-transcription-'.uniqid().'.mp3';

    exec(command: sprintf(
        'ffmpeg -hide_banner -loglevel error -f lavfi -i anullsrc=r=44100:cl=mono -t %d -y %s 2>&1',
        $seconds,
        escapeshellarg($path),
    ), result_code: $exitCode);

    expect($exitCode)->toBe(0);

    $contents = (string) file_get_contents($path);

    @unlink($path);

    return UploadedFile::fake()->createWithContent(name: 'запись.mp3', content: $contents);
}

/**
 * Модель расшифровки в каталоге: минута записи стоит 60 ₽, наценка 100%.
 */
function sectionTranscriptionModel(): AudioModel
{
    return AudioModel::factory()->transcription()->create([
        'markup_percent' => 100,
        'provider_unit_price' => 6_000_000,
    ]);
}

test('переключатель показывает звук в текст, и его форма просит запись вместо текста', function (): void {
    sectionSpeechVoice();
    $transcription = sectionTranscriptionModel();

    $this->actingAs(User::factory()->create(['balance' => 1_000_000]));

    Livewire::test(Audios::class)
        ->assertSeeHtml('id="audio-prompt"')
        ->call('setKind', AudioKind::Transcription->value)
        ->assertSet('kind', AudioKind::Transcription->value)
        ->assertSet('audioModelId', $transcription->id)
        ->assertSet('audioVoiceId', null)
        ->assertSet('durationSeconds', null)
        ->assertSeeHtml('id="audio-source"')
        ->assertSee('Звук в текст')
        ->assertSee('Перетащите запись сюда')
        ->assertSee('или нажмите, чтобы выбрать файл')
        ->assertDontSeeHtml('id="audio-prompt"')
        ->assertSee('mp3, wav, m4a или ogg, не больше 100 МБ');
});

test('цена расшифровки появляется после загрузки записи', function (): void {
    sectionTranscriptionModel();

    $this->actingAs(User::factory()->create(['balance' => 1_000_000]));

    $component = Livewire::test(Audios::class)->call('setKind', AudioKind::Transcription->value);

    expect($component->instance()->estimatedPrice())->toBeNull();

    $component->set('sourceFile', sectionTranscriptionUpload());

    // Полторы минуты записи по 60 ₽ за минуту и наценка 100% дают 180 ₽.
    expect($component->instance()->sourceDurationSeconds())->toBe(90)
        ->and($component->instance()->estimatedPrice())->toBe(180_00);

    $component->assertSee('Длительность записи: 90 с');
});

test('одна отрисовка формы читает длительность записи один раз', function (string $output, int $exitCode): void {
    sectionTranscriptionModel();

    $this->actingAs(User::factory()->create(['balance' => 1_000_000]));

    $component = Livewire::test(Audios::class)->call('setKind', AudioKind::Transcription->value);

    Process::fake(['*ffprobe*' => Process::result(output: $output, exitCode: $exitCode)]);

    $component->set('sourceFile', UploadedFile::fake()->create(name: 'запись.mp3', kilobytes: 10, mimeType: 'audio/mpeg'));

    // Длительность спрашивают и подпись под полем, и цена, и проверка
    // читаемости записи, а разбор контейнера — запуск подпроцесса: одна
    // отрисовка обязана обойтись одним.
    Process::assertRanTimes(
        callback: static fn (PendingProcess $process): bool => is_array($process->command) && $process->command[0] === 'ffprobe',
        times: 1,
    );
})->with([
    'запись прочитана' => ['90.0', 0],
    'запись не прочитана' => ['', 1],
]);

test('запись неподходящего формата к запуску не принимается', function (): void {
    sectionTranscriptionModel();

    $this->actingAs(User::factory()->create(['balance' => 1_000_000]));

    Livewire::test(Audios::class)
        ->call('setKind', AudioKind::Transcription->value)
        ->set('sourceFile', UploadedFile::fake()->create('заметки.txt', 10))
        ->call('startGeneration')
        ->assertHasErrors(['sourceFile' => 'mimes']);

    expect(AudioGeneration::query()->count())->toBe(0);
});

test('расшифровка без записи не запускается и говорит об этом', function (): void {
    sectionTranscriptionModel();

    $this->actingAs(User::factory()->create(['balance' => 1_000_000]));

    Livewire::test(Audios::class)
        ->call('setKind', AudioKind::Transcription->value)
        ->call('startGeneration')
        ->assertHasErrors(['sourceFile' => 'required'])
        ->assertHasNoErrors('prompt');

    expect(AudioGeneration::query()->count())->toBe(0);
});

test('нехватка средств на расшифровку объясняется у поля записи', function (): void {
    sectionTranscriptionModel();

    $this->actingAs(User::factory()->create(['balance' => 100_00]));

    Livewire::test(Audios::class)
        ->call('setKind', AudioKind::Transcription->value)
        ->set('sourceFile', sectionTranscriptionUpload())
        ->call('startGeneration')
        ->assertHasErrors('sourceFile')
        ->assertSee('Не хватает');

    expect(AudioGeneration::query()->count())->toBe(0);
});

test('запуск расшифровки из формы создаёт генерацию и очищает поле записи', function (): void {
    $model = sectionTranscriptionModel();
    $user = User::factory()->create(['balance' => 1_000_000]);

    $this->actingAs($user);

    Livewire::test(Audios::class)
        ->call('setKind', AudioKind::Transcription->value)
        ->set('sourceFile', sectionTranscriptionUpload())
        ->call('startGeneration')
        ->assertHasNoErrors()
        ->assertSet('sourceFile', null);

    $generation = AudioGeneration::query()->firstOrFail();

    expect($generation->kind)->toBe(AudioKind::Transcription)
        ->and($generation->audio_model_id)->toBe($model->id)
        ->and($generation->duration_seconds)->toBe(90)
        ->and($generation->held_amount)->toBe(180_00)
        ->and($generation->sourceAudio())->not->toBeNull();
});

test('карточка расшифровки показывает текст с копированием и плеер записи', function (): void {
    $user = User::factory()->create();

    $generation = AudioGeneration::factory()
        ->for($user)
        ->transcription()
        ->succeeded()
        ->create(['transcript' => 'Здравствуйте, это расшифровка.']);

    // Файл держится переменной: временный файл тестовой фабрики исчезает
    // вместе с объектом, и путь к нему стал бы недействительным.
    $record = sectionTranscriptionUpload(1);

    $generation->addMedia($record->getRealPath())
        ->preservingOriginal()
        ->usingFileName('source.mp3')
        ->toMediaCollection(AudioGeneration::SOURCE_COLLECTION);

    $this->actingAs($user);

    Livewire::test(Audios::class)
        ->assertSee('Здравствуйте, это расшифровка.')
        ->assertSee('Копировать')
        ->assertSee('Показать целиком')
        ->assertSeeHtml('source.mp3')
        ->call('openGeneration', $generation->id)
        ->assertSee('Текст из записи')
        ->assertSee('Исходный файл')
        ->assertDontSee('Скачать');
});

test('история разбита на страницы и прежние генерации доступны переходом', function (): void {
    $user = User::factory()->create();
    $model = AudioModel::factory()->create();

    $generations = AudioGeneration::factory()
        ->count(25)
        ->for($user)
        ->for($model, 'audioModel')
        ->sequence(fn (Sequence $sequence): array => [
            'prompt' => 'Генерация номер '.$sequence->index,
        ])
        ->create();

    $oldest = $generations->first();

    $this->actingAs($user);

    Livewire::test(Audios::class)
        ->assertSee('Генерация номер 24')
        ->assertDontSee('Генерация номер 0')
        ->assertSeeHtml('Постраничная навигация')
        ->call('gotoPage', 2)
        ->assertSee('Генерация номер 0')
        ->assertDontSee('Генерация номер 24');

    expect($oldest->prompt)->toBe('Генерация номер 0');
});

test('незавершённая генерация на прежней странице держит опрос страницы', function (): void {
    $user = User::factory()->create();
    $model = AudioModel::factory()->create();

    AudioGeneration::factory()
        ->count(21)
        ->for($user)
        ->for($model, 'audioModel')
        ->create(['status' => MediaGenerationStatus::Succeeded]);

    AudioGeneration::factory()
        ->for($user)
        ->for($model, 'audioModel')
        ->create(['status' => MediaGenerationStatus::Queued, 'created_at' => now()->subDay()]);

    $this->actingAs($user);

    // Опрос страницы включает сама разметка: незавершённая генерация не обязана
    // попасть на открытую страницу, чтобы за ней следили.
    Livewire::test(Audios::class)->assertSeeHtml('wire:poll.5s');
});

test('у отменённой и отказавшей генерации подпись говорит о возврате, а не об удержании', function (): void {
    $user = User::factory()->create();
    $model = AudioModel::factory()->create();

    AudioGeneration::factory()->for($user)->for($model, 'audioModel')->create([
        'status' => MediaGenerationStatus::Cancelled,
        'held_amount' => 12_00,
        'charged_amount' => null,
        'finished_at' => now(),
    ]);

    $this->actingAs($user);

    Livewire::test(Audios::class)
        ->assertSee('Возвращено')
        ->assertDontSee('Удержано');
});

test('модель, которой нужен текст песни, без него запуск не принимает', function (): void {
    AudioModel::factory()->music()->create([
        'requires_lyrics' => true,
        'markup_percent' => 100,
        'provider_unit_price' => 20_000,
    ]);

    $this->actingAs(User::factory()->create(['balance' => 1_000_000]));

    Livewire::test(Audios::class)
        ->call('setKind', AudioKind::Music->value)
        ->set('prompt', 'спокойный эмбиент')
        ->call('startGeneration')
        ->assertHasErrors(['lyrics' => 'required']);

    expect(AudioGeneration::query()->count())->toBe(0);

    Livewire::test(Audios::class)
        ->call('setKind', AudioKind::Music->value)
        ->set('prompt', 'спокойный эмбиент')
        ->set('lyrics', 'первая строчка')
        ->call('startGeneration')
        ->assertHasNoErrors();

    expect(AudioGeneration::query()->count())->toBe(1);
});

test('модель, которой текст песни необязателен, без него запускается', function (): void {
    AudioModel::factory()->music()->create([
        'markup_percent' => 100,
        'provider_unit_price' => 20_000,
    ]);

    $this->actingAs(User::factory()->create(['balance' => 1_000_000]));

    Livewire::test(Audios::class)
        ->call('setKind', AudioKind::Music->value)
        ->set('prompt', 'спокойный эмбиент')
        ->call('startGeneration')
        ->assertHasNoErrors();

    expect(AudioGeneration::query()->count())->toBe(1);
});

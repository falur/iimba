<?php

declare(strict_types=1);

use App\Actions\Audio\CompleteAudioGeneration;
use App\Actions\Audio\RunAudioGeneration;
use App\Actions\Audio\StartAudioGeneration;
use App\Data\Audio\AudioGenerationRequestData;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use App\Livewire\Audio\Audios;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');

    Config::set('fal.key', 'test-key');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('fal.preparation.timeout', 30);
    Config::set('fal.preparation.interval', 1);
    Config::set('billing.usd_rate_kopecks', 10000);
    Config::set('billing.media_hold_lifetime_minutes', 120);

    Http::preventStrayRequests();

    // Ожидание подготовительной ступени идёт по часам, поэтому сон двигает
    // и их: иначе срок ожидания не истёк бы никогда.
    Sleep::fake(syncWithCarbon: true);
});

/**
 * Настоящая запись образца голоса заданной длительности.
 */
function voiceSampleUpload(int $seconds = 60): UploadedFile
{
    $path = sys_get_temp_dir().'/voice-sample-'.uniqid().'.mp3';

    exec(command: sprintf(
        'ffmpeg -hide_banner -loglevel error -f lavfi -i anullsrc=r=44100:cl=mono -t %d -y %s 2>&1',
        $seconds,
        escapeshellarg($path),
    ), result_code: $exitCode);

    expect($exitCode)->toBe(0);

    return new UploadedFile(path: $path, originalName: 'образец.mp3', test: true);
}

/**
 * Ответы провайдера: подготовительная ступень отдаёт слепок голоса, основная —
 * файл озвучки.
 */
function fakeTwoStageResponses(string $preparationStatus = 'COMPLETED', bool $preparationFails = false): void
{
    Http::fake([
        'queue.fal.test/fal-ai/clone-voice/requests/*/status' => Http::response(['status' => $preparationStatus]),
        'queue.fal.test/fal-ai/clone-voice/requests/*' => Http::response([
            'speaker_embedding' => ['url' => 'https://storage.fal.test/embedding.safetensors'],
        ]),
        'queue.fal.test/fal-ai/clone-voice*' => $preparationFails
            ? Http::response(['detail' => 'bad request'], 422)
            : Http::response(['request_id' => 'req-clone', 'status' => 'IN_QUEUE']),
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/result.mp3']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-tts', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response('содержимое-звука'),
    ]);
}

/**
 * Двухступенчатая модель озвучки: подготовка по 60 ₽ за минуту образца,
 * озвучка по 10 ₽ за тысячу знаков, наценка 100%.
 */
function twoStageSpeechModel(): AudioModel
{
    return AudioModel::factory()->twoStage()->create([
        'markup_percent' => 100,
        'model_code' => 'fal-ai/qwen-tts',
        'provider_unit_price' => 1_000_000,
        'preparation_model_code' => 'fal-ai/clone-voice',
        'preparation_provider_unit_price' => 6_000_000,
    ]);
}

/**
 * Запуск озвучки образцом голоса.
 */
function startSampleSpeech(AudioModel $model, ?User $user = null, int $sampleSeconds = 60): AudioGeneration
{
    $user ??= User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'Здравствуйте, это озвучка голосом с записи',
            sourceFile: voiceSampleUpload($sampleSeconds),
        ),
    );

    expect($result->isStarted)->toBeTrue();

    return AudioGeneration::query()->findOrFail($result->generationId);
}

test('озвучка голосом с образца уходит провайдеру одним обращением', function (): void {
    Queue::fake();
    fakeTwoStageResponses();

    $model = AudioModel::factory()->speechFromSample()->create([
        'model_code' => 'fal-ai/chatterbox',
        'markup_percent' => 100,
        'provider_unit_price' => 1_000_000,
    ]);

    $generation = startSampleSpeech($model);

    app(RunAudioGeneration::class)->handle($generation->id);

    expect($generation->refresh()->provider_request_id)->toBe('req-tts')
        ->and($generation->preparation_request_id)->toBeNull();

    Http::assertSent(function (Request $request) use ($model): bool {
        if (! str_contains(haystack: $request->url(), needle: $model->model_code) || $request->method() !== 'POST') {
            return false;
        }

        return str_starts_with(haystack: (string) ($request->data()['audio_url'] ?? ''), needle: 'data:')
            && $request->data()['text'] === 'Здравствуйте, это озвучка голосом с записи';
    });
});

test('двухступенчатая озвучка сначала снимает слепок голоса, затем озвучивает им текст', function (): void {
    Queue::fake();
    fakeTwoStageResponses();

    $generation = startSampleSpeech(twoStageSpeechModel());

    app(RunAudioGeneration::class)->handle($generation->id);

    // Идентификатор подготовки хранится рядом с основным: провайдер выставляет
    // счёт за каждое обращение отдельно, и сверка складывает оба.
    expect($generation->refresh()->provider_request_id)->toBe('req-tts')
        ->and($generation->preparation_request_id)->toBe('req-clone')
        ->and($generation->reconciliationRequestIds())->toBe(['req-tts', 'req-clone']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains(haystack: $request->url(), needle: 'fal-ai/clone-voice')
        && str_starts_with(haystack: (string) ($request->data()['audio_url'] ?? ''), needle: 'data:'));

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains(haystack: $request->url(), needle: 'fal-ai/qwen-tts')
        && $request->data()['speaker_voice_embedding_file_url'] === 'https://storage.fal.test/embedding.safetensors'
        && ! array_key_exists(key: 'audio_url', array: $request->data()));
});

test('не удавшаяся подготовка завершает генерацию отказом с полным возвратом', function (bool $preparationFails, string $status): void {
    Queue::fake();
    fakeTwoStageResponses(preparationStatus: $status, preparationFails: $preparationFails);

    $user = User::factory()->create(['balance' => 1_000_000]);
    $generation = startSampleSpeech(model: twoStageSpeechModel(), user: $user);
    $held = $generation->held_amount;

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->not->toBeNull()
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->provider_request_id)->toBeNull()
        ->and($user->refresh()->balance)->toBe(1_000_000)
        ->and($generation->activeHold())->toBeNull()
        ->and($held)->toBeGreaterThan(0);

    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains(haystack: $request->url(), needle: 'fal-ai/qwen-tts'));
})->with([
    'провайдер отказал в постановке' => [true, 'COMPLETED'],
    'ступень не завершилась за отведённый срок' => [false, 'IN_PROGRESS'],
]);

test('двухступенчатая генерация списывает сумму обеих ступеней', function (): void {
    Queue::fake();
    fakeTwoStageResponses();

    $user = User::factory()->create(['balance' => 1_000_000]);
    $generation = startSampleSpeech(model: twoStageSpeechModel(), user: $user, sampleSeconds: 60);

    // Озвучка: 42 знака по 10 ₽ за тысячу — 42 копейки с наценкой 100%.
    // Подготовка: минута образца по 60 ₽ с той же наценкой — 120 ₽.
    expect($generation->duration_seconds)->toBe(60)
        ->and($generation->prompt_characters)->toBe(42)
        ->and($generation->held_amount)->toBe(120_00 + 84);

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $charge = $generation->balanceOperations()
        ->where('type', BalanceOperationType::Charge)
        ->first();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->charged_amount)->toBe(120_00 + 84)
        ->and($charge?->amount)->toBe(120_00 + 84)
        ->and($charge?->status)->toBe(BalanceOperationStatus::Closed)
        ->and($generation->resultAudio())->not->toBeNull();
});

test('генерация на модели с образцом голоса справочного голоса не получает', function (): void {
    Queue::fake();
    fakeTwoStageResponses();

    $model = AudioModel::factory()->speechFromSample()->create(['model_code' => 'fal-ai/chatterbox']);
    AudioVoice::factory()->for($model, 'audioModel')->create();

    $generation = startSampleSpeech($model);

    expect($generation->audio_voice_id)->toBeNull()
        ->and($model->acceptsVoice())->toBeFalse();
});

test('форма модели с образцом просит запись вместо списка голосов', function (): void {
    $model = AudioModel::factory()->speechFromSample()->create([
        'model_code' => 'fal-ai/chatterbox',
        'sort_order' => 0,
    ]);
    AudioVoice::factory()->for($model, 'audioModel')->create(['voice_id' => 'ru-RU-Alena']);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('selectModel', $model->id)
        ->assertSeeHtml('id="audio-source"')
        ->assertSeeHtml('id="audio-prompt"')
        ->assertSee('mp3, wav, m4a или ogg')
        ->assertDontSee('ru-RU-Alena');
});

test('озвучка образцом требует текст: цена считается по его длине', function (): void {
    $model = AudioModel::factory()->speechFromSample()->create([
        'model_code' => 'fal-ai/chatterbox',
        'sort_order' => 0,
    ]);

    expect($model->requiresPrompt())->toBeTrue();

    Process::fake(['*ffprobe*' => Process::result('10.0')]);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('selectModel', $model->id)
        ->set('sourceFile', UploadedFile::fake()->create(name: 'образец.mp3', kilobytes: 10, mimeType: 'audio/mpeg'))
        ->set('prompt', '')
        ->call('startGeneration')
        ->assertHasErrors(['prompt'])
        ->assertHasNoErrors(['sourceFile']);

    expect(AudioGeneration::query()->count())->toBe(0);
});

test('отказ подготовки виден пользователю понятной формулировкой', function (): void {
    Queue::fake();
    fakeTwoStageResponses(preparationFails: true);

    $generation = startSampleSpeech(twoStageSpeechModel());

    app(RunAudioGeneration::class)->handle($generation->id);

    expect($generation->refresh()->failure_reason)->toBe(MediaGenerationFailureReason::ProviderError)
        ->and($generation->failure_reason?->label())->not->toBe('');
});

test('переход на модель со справочным голосом оставляет загруженный образец в стороне', function (): void {
    Queue::fake();
    fakeTwoStageResponses();
    Process::fake(['*ffprobe*' => Process::result('10.0')]);

    $sampleModel = AudioModel::factory()->speechFromSample()->create(['model_code' => 'fal-ai/chatterbox']);
    $plainModel = AudioModel::factory()->create(['model_code' => 'fal-ai/plain-tts']);
    AudioVoice::factory()->for($plainModel, 'audioModel')->create(['voice_id' => 'ru-RU-Alena']);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('selectModel', $sampleModel->id)
        ->set('sourceFile', UploadedFile::fake()->create(name: 'образец.mp3', kilobytes: 10, mimeType: 'audio/mpeg'))
        ->call('selectModel', $plainModel->id)
        ->assertSet('sourceFile', null)
        ->set('prompt', 'Здравствуйте, это обычная озвучка')
        ->call('startGeneration')
        ->assertHasNoErrors();

    $generation = AudioGeneration::query()->sole();

    // Образец остаётся при себе: модели со справочным голосом поля для него
    // нет вовсе, и запрос унёс бы его полем чужого назначения.
    expect($generation->audio_model_id)->toBe($plainModel->id)
        ->and($generation->sourceAudio())->toBeNull();

    app(RunAudioGeneration::class)->handle($generation->id);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains(haystack: $request->url(), needle: 'fal-ai/plain-tts')
        && ! array_key_exists(key: 'image_url', array: $request->data())
        && ! array_key_exists(key: 'audio_url', array: $request->data()));
});

test('модель со справочным голосом присланный ей образец не хранит и провайдеру не шлёт', function (): void {
    Queue::fake();
    fakeTwoStageResponses();

    $model = AudioModel::factory()->create(['model_code' => 'fal-ai/plain-tts']);
    $voice = AudioVoice::factory()->for($model, 'audioModel')->create(['voice_id' => 'ru-RU-Alena']);

    $result = app(StartAudioGeneration::class)->handle(
        user: User::factory()->create(['balance' => 1_000_000]),
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'Здравствуйте, это обычная озвучка',
            audioVoiceId: $voice->id,
            sourceFile: voiceSampleUpload(10),
        ),
    );

    expect($result->isStarted)->toBeTrue();

    $generation = AudioGeneration::query()->findOrFail($result->generationId);

    expect($generation->sourceAudio())->toBeNull();

    app(RunAudioGeneration::class)->handle($generation->id);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains(haystack: $request->url(), needle: 'fal-ai/plain-tts')
        && ! array_key_exists(key: 'image_url', array: $request->data()));
});

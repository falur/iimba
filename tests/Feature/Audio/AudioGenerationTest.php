<?php

declare(strict_types=1);

use App\Actions\Audio\PollAudioGeneration;
use App\Actions\Audio\RunAudioGeneration;
use App\Actions\Audio\StartAudioGeneration;
use App\Data\Audio\AudioGenerationRequestData;
use App\Data\Audio\AudioGenerationStartResultData;
use App\Enums\AudioVoicePreviewState;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationRefusalReason;
use App\Enums\MediaGenerationStatus;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Support\MediaGenerationWatch;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');

    // Очередь подменяется: задачи выполнения и опроса вызываются в тестах явно,
    // а синхронная очередь превратила бы опрос в бесконечную рекурсию.
    Queue::fake();

    Config::set('fal.key', 'test-key');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('billing.media_hold_lifetime_minutes', 120);

    Http::preventStrayRequests();
});

/**
 * Ответы провайдера по очереди генерации аудио.
 */
function fakeAudioQueueResponses(
    string $status = 'COMPLETED',
    bool $submitFails = false,
    bool $statusFails = false,
): void {
    Http::fake([
        'queue.fal.test/*/requests/*/status' => $statusFails
            ? Http::response(['detail' => 'gone'], 404)
            : Http::response(['status' => $status]),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/result.mp3']]),
        'queue.fal.test/*' => $submitFails
            ? Http::response(['detail' => 'bad request'], 422)
            : Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response('содержимое-звука'),
    ]);
}

/**
 * Голос включённой модели озвучки. Сама модель доступна по связи голоса,
 * поэтому отдельно возвращать её не нужно.
 */
function speechVoice(): AudioVoice
{
    $model = AudioModel::factory()->create(['markup_percent' => 100, 'provider_unit_price' => 1_000_000]);

    return AudioVoice::factory()->for($model, 'audioModel')->create(['voice_id' => 'ru-RU-Alena']);
}

/**
 * Запуск генерации озвучки от имени аккаунта с балансом.
 */
function startSpeechGeneration(
    ?AudioModel $model = null,
    ?AudioVoice $voice = null,
    ?User $user = null,
    string $prompt = 'Здравствуйте, это проверка озвучки',
): AudioGenerationStartOutcome {
    if ($model === null && $voice === null) {
        $voice = speechVoice();
    }

    $model ??= $voice?->audioModel;
    $user ??= User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: (int) $model?->id,
            prompt: $prompt,
            audioVoiceId: $voice?->id,
        ),
    );

    return new AudioGenerationStartOutcome($user, $result);
}

/**
 * Аккаунт и итог его запуска: тестам нужны оба, а кортежей проект
 * не использует.
 */
final class AudioGenerationStartOutcome
{
    public function __construct(
        public User $user,
        public AudioGenerationStartResultData $result,
    ) {}

    public function generation(): AudioGeneration
    {
        return AudioGeneration::query()->findOrFail($this->result->generationId);
    }
}

/**
 * Тело запроса, ушедшего провайдеру на постановку в очередь.
 *
 * @return array<string, mixed>
 */
function submittedAudioBody(): array
{
    $body = [];

    Http::recorded(function (Request $request) use (&$body): bool {
        if ($request->method() === 'POST' && ! str_contains($request->url(), '/requests/')) {
            $body = $request->data();
        }

        return true;
    });

    return $body;
}

test('запуск удерживает объявленную цену и ставит задачу выполнения в очередь', function (): void {
    $outcome = startSpeechGeneration(prompt: str_repeat('а', 1000));
    $generation = $outcome->generation();
    $hold = $generation->activeHold();

    expect($outcome->result->isStarted)->toBeTrue()
        ->and($generation->status)->toBe(MediaGenerationStatus::Queued)
        ->and($generation->prompt_characters)->toBe(1000)
        ->and($generation->duration_seconds)->toBeNull()
        ->and($generation->held_amount)->toBe(20_00)
        ->and($hold?->type)->toBe(BalanceOperationType::Hold)
        ->and($hold?->status)->toBe(BalanceOperationStatus::Active)
        ->and($hold?->amount)->toBe(20_00);

    RunAudioGeneration::assertPushed(
        fn (RunAudioGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
});

test('запуск запоминает голос, наценку и вид модели', function (): void {
    $voice = speechVoice();

    $generation = startSpeechGeneration(voice: $voice)->generation();

    expect($generation->audio_voice_id)->toBe($voice->id)
        ->and($generation->kind)->toBe($voice->audioModel->kind)
        ->and($generation->markup_percent)->toBe(100)
        ->and($generation->audioModel->is($voice->audioModel))->toBeTrue();
});

test('запуск музыки записывает текст песни и заказанную длительность', function (): void {
    $model = AudioModel::factory()->music()->create(['provider_unit_price' => 20_000]);
    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'Спокойная гитара',
            lyrics: 'Первый куплет',
            durationSeconds: 60,
        ),
    );

    $generation = AudioGeneration::query()->findOrFail($result->generationId);

    expect($generation->lyrics)->toBe('Первый куплет')
        ->and($generation->duration_seconds)->toBe(60)
        ->and($generation->audio_voice_id)->toBeNull();
});

test('недоступная модель генерацию не запускает и удержания не создаёт', function (string $state): void {
    $model = AudioModel::factory()->{$state}()->create();
    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(audioModelId: $model->id, prompt: 'Текст'),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::ModelUnavailable)
        ->and(AudioGeneration::query()->count())->toBe(0)
        ->and($user->refresh()->balanceOperations()->count())->toBe(0);
})->with([
    'выключена администратором' => ['inactive'],
    'убрана из перечня' => ['unlisted'],
    'не поддерживается' => ['unsupported'],
    'без формулы' => ['withoutPriceRule'],
    'без цены провайдера' => ['withoutProviderPrice'],
]);

test('озвучка без доступного голоса не запускается', function (): void {
    $voice = speechVoice();
    $voice->preview_state = AudioVoicePreviewState::Unsupported;
    $voice->save();

    $outcome = startSpeechGeneration(voice: $voice);

    expect($outcome->result->isStarted)->toBeFalse()
        ->and($outcome->result->refusalReason)->toBe(MediaGenerationRefusalReason::VoiceUnavailable)
        ->and(AudioGeneration::query()->count())->toBe(0);
});

test('чужой голос модели не подходит', function (): void {
    $model = speechVoice()->audioModel;
    $foreign = AudioVoice::factory()->create();

    $outcome = startSpeechGeneration(model: $model, voice: $foreign);

    expect($outcome->result->refusalReason)->toBe(MediaGenerationRefusalReason::VoiceUnavailable);
});

test('озвучка без выбранного голоса не запускается', function (): void {
    $model = speechVoice()->audioModel;

    $outcome = startSpeechGeneration(model: $model, voice: null);

    expect($outcome->result->refusalReason)->toBe(MediaGenerationRefusalReason::VoiceUnavailable);
});

test('текст длиннее предела модели генерацию не запускает', function (): void {
    $voice = speechVoice();
    $model = $voice->audioModel;
    $model->max_prompt_characters = 100;
    $model->save();

    $outcome = startSpeechGeneration(voice: $voice, prompt: str_repeat('а', 101));

    expect($outcome->result->isStarted)->toBeFalse()
        ->and($outcome->result->refusalReason)->toBe(MediaGenerationRefusalReason::PromptTooLong)
        ->and(AudioGeneration::query()->count())->toBe(0);
});

test('длительность вне границ модели генерацию не запускает', function (): void {
    $model = AudioModel::factory()->soundEffect()->create(['provider_unit_price' => 20_000]);
    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'Скрип двери',
            durationSeconds: (int) $model->duration_max + 1,
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::ModelUnavailable)
        ->and(AudioGeneration::query()->count())->toBe(0);
});

test('исчерпанный предел одновременных генераций считает и соседние домены', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    AudioGeneration::factory()->for($user)->count(2)->create();
    VideoGeneration::factory()->for($user)->create();

    $outcome = startSpeechGeneration(user: $user);

    expect($outcome->result->isStarted)->toBeFalse()
        ->and($outcome->result->refusalReason)->toBe(MediaGenerationRefusalReason::ConcurrencyLimit)
        ->and($outcome->result->pendingCount)->toBe(3);
});

test('нехватка средств называет недостающую сумму и записи не создаёт', function (): void {
    $user = User::factory()->create(['balance' => 100]);

    $outcome = startSpeechGeneration(voice: speechVoice(), user: $user, prompt: str_repeat('а', 1000));

    expect($outcome->result->isStarted)->toBeFalse()
        ->and($outcome->result->refusalReason)->toBe(MediaGenerationRefusalReason::InsufficientFunds)
        ->and($outcome->result->shortfallAmount)->toBe(19_00)
        ->and(AudioGeneration::query()->count())->toBe(0)
        ->and($user->refresh()->balanceOperations()->count())->toBe(0);
});

test('отправка провайдеру кладёт текст в поле модели и сохраняет идентификатор запроса', function (): void {
    fakeAudioQueueResponses(status: 'IN_QUEUE');

    $generation = startSpeechGeneration()->generation();

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $body = submittedAudioBody();

    expect($generation->status)->toBe(MediaGenerationStatus::Running)
        ->and($generation->provider_request_id)->toBe('req-42')
        ->and($generation->started_at)->not->toBeNull()
        ->and($body['text'] ?? null)->toBe('Здравствуйте, это проверка озвучки')
        ->and($body)->not->toHaveKey('prompt')
        ->and($body['voice'] ?? null)->toBe('ru-RU-Alena');

    PollAudioGeneration::assertPushed(
        fn (PollAudioGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
});

test('вложенный путь поля голоса уходит провайдеру объектом', function (): void {
    fakeAudioQueueResponses(status: 'IN_QUEUE');

    $model = AudioModel::factory()->withNestedVoiceField()->create(['provider_unit_price' => 1_000_000]);
    $voice = AudioVoice::factory()->for($model, 'audioModel')->create(['voice_id' => 'Wise_Woman']);

    $generation = startSpeechGeneration(model: $model, voice: $voice)->generation();

    app(RunAudioGeneration::class)->handle($generation->id);

    $body = submittedAudioBody();

    // Путь не уходит плоским ключом: проверяется сам перечень полей тела,
    // потому что точка в имени ключа читается как обращение во вложенный объект.
    expect($body['voice_setting'] ?? null)->toBe(['voice_id' => 'Wise_Woman'])
        ->and(array_keys($body))->not->toContain('voice_setting.voice_id');
});

test('длительность уходит в единице поля модели', function (int $durationSeconds, string $field, int $sent): void {
    fakeAudioQueueResponses(status: 'IN_QUEUE');

    $model = $field === 'music_length_ms'
        ? AudioModel::factory()->perMinute()->create(['provider_unit_price' => 6_000_000])
        : AudioModel::factory()->music()->create(['provider_unit_price' => 20_000]);

    $user = User::factory()->create(['balance' => 10_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'Спокойная гитара',
            lyrics: 'Куплет',
            durationSeconds: $durationSeconds,
        ),
    );

    app(RunAudioGeneration::class)->handle((int) $result->generationId);

    $body = submittedAudioBody();

    expect($body[$field] ?? null)->toBe($sent)
        ->and($body['lyrics'] ?? null)->toBe('Куплет');
})->with([
    'секунды' => [60, 'duration', 60],
    'миллисекунды' => [60, 'music_length_ms', 60000],
]);

test('поля, без которых запрос выполнится не так, уходят всегда', function (): void {
    fakeAudioQueueResponses(status: 'IN_QUEUE');

    Config::set('fal.audio_models', [
        'fal-ai/fixed-test' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.10',
            'fixed' => ['output_format' => 'url', 'num_samples' => '1'],
        ],
    ]);

    $model = AudioModel::factory()->create([
        'model_code' => 'fal-ai/fixed-test',
        'provider_unit_price' => 1_000_000,
    ]);
    $voice = AudioVoice::factory()->for($model, 'audioModel')->create();

    $generation = startSpeechGeneration(model: $model, voice: $voice)->generation();

    app(RunAudioGeneration::class)->handle($generation->id);

    $body = submittedAudioBody();

    expect($body['output_format'] ?? null)->toBe('url')
        ->and($body['num_samples'] ?? null)->toBe(1);
});

test('отказ провайдера в постановке возвращает удержание целиком', function (): void {
    fakeAudioQueueResponses(submitFails: true);

    $outcome = startSpeechGeneration(prompt: str_repeat('а', 1000));
    $generation = $outcome->generation();

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::ProviderError)
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->activeHold())->toBeNull()
        ->and($outcome->user->refresh()->balance)->toBe(1_000_000);
});

test('отменённая до старта генерация запроса провайдеру не отправляет', function (): void {
    Http::fake();

    $generation = startSpeechGeneration()->generation();
    $generation->status = MediaGenerationStatus::Cancelled;
    $generation->save();

    app(RunAudioGeneration::class)->handle($generation->id);

    Http::assertNothingSent();

    expect($generation->refresh()->provider_request_id)->toBeNull();
});

test('опрос незавершённого запроса переставляет себя с отметкой присмотра', function (): void {
    fakeAudioQueueResponses(status: 'IN_PROGRESS');

    $generation = startSpeechGeneration()->generation();
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-42';
    $generation->started_at = now();
    $generation->save();

    app(PollAudioGeneration::class)->handle($generation->id);

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Running)
        ->and(app(MediaGenerationWatch::class)->isWatched(
            kind: MediaGenerationKind::Audio,
            generationId: $generation->id,
        ))->toBeTrue();

    PollAudioGeneration::assertPushed(
        fn (PollAudioGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
});

test('генерация без подтверждённого запроса провайдера завершается отказом с возвратом', function (): void {
    Http::fake();

    $outcome = startSpeechGeneration(prompt: str_repeat('а', 1000));
    $generation = $outcome->generation();
    $generation->status = MediaGenerationStatus::Running;
    $generation->started_at = now();
    $generation->save();

    app(PollAudioGeneration::class)->handle($generation->id);

    Http::assertNothingSent();

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::ProviderError)
        ->and($outcome->user->refresh()->balance)->toBe(1_000_000);
});

test('истёкший срок удержания завершает генерацию отказом с полным возвратом', function (): void {
    Http::fake();

    $outcome = startSpeechGeneration(prompt: str_repeat('а', 1000));
    $generation = $outcome->generation();
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-42';
    $generation->started_at = now();
    $generation->created_at = now()->subMinutes(121);
    $generation->save();

    app(PollAudioGeneration::class)->handle($generation->id);

    Http::assertNothingSent();

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::HoldExpired)
        ->and($outcome->user->refresh()->balance)->toBe(1_000_000);
});

test('ошибка провайдера при опросе завершает генерацию отказом с возвратом', function (): void {
    fakeAudioQueueResponses(statusFails: true);

    $outcome = startSpeechGeneration(prompt: str_repeat('а', 1000));
    $generation = $outcome->generation();
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-42';
    $generation->started_at = now();
    $generation->save();

    app(PollAudioGeneration::class)->handle($generation->id);

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::ProviderError)
        ->and($outcome->user->refresh()->balance)->toBe(1_000_000);
});

test('оборвавшаяся связь при опросе генерацию не завершает, а переносит шаг', function (): void {
    Http::fake([
        'queue.fal.test/*/requests/*/status' => fn (): never => throw new ConnectionException('cURL error 28: Operation timed out'),
    ]);

    $outcome = startSpeechGeneration();
    $generation = $outcome->generation();
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-42';
    $generation->started_at = now();
    $generation->save();

    app(PollAudioGeneration::class)->handle($generation->id);

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Running)
        ->and($generation->activeHold())->not->toBeNull();

    PollAudioGeneration::assertPushed(
        fn (PollAudioGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
});

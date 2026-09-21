<?php

declare(strict_types=1);

use App\Actions\Audio\DeleteAudioGeneration;
use App\Actions\Audio\PollAudioGeneration;
use App\Actions\Audio\RunAudioGeneration;
use App\Actions\Audio\StartAudioGeneration;
use App\Actions\Billing\ReconcileMediaCharges;
use App\Actions\Media\ResumeAbandonedMediaGenerations;
use App\Data\Audio\AudioGenerationRequestData;
use App\Data\Audio\AudioGenerationStartResultData;
use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationRefusalReason;
use App\Enums\MediaGenerationStatus;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\User;
use App\Support\MediaGenerationWatch;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');
    Queue::fake();

    Config::set('fal.key', 'test-key');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.admin_key', 'test-admin-key');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('billing.usd_rate_kopecks', 10000);
    Config::set('billing.media_hold_lifetime_minutes', 120);
    Config::set('billing.reconcile_lag_hours', 24);
    Config::set('billing.reconcile_max_age_days', 7);
    Config::set('billing.reconcile_threshold_kopecks', 100);

    Http::preventStrayRequests();
});

/**
 * Настоящая запись заданной длительности во временном файле: её разбирает
 * тот же `ffprobe`, которым приложение читает длительность загруженной
 * записи, поэтому содержимым её не подделать.
 */
function transcriptionUpload(int $seconds = 90): UploadedFile
{
    $path = sys_get_temp_dir().'/transcription-'.uniqid().'.mp3';

    exec(command: sprintf(
        'ffmpeg -hide_banner -loglevel error -f lavfi -i anullsrc=r=44100:cl=mono -t %d -y %s 2>&1',
        $seconds,
        escapeshellarg($path),
    ), result_code: $exitCode);

    expect($exitCode)->toBe(0);

    return new UploadedFile(path: $path, originalName: 'запись.mp3', test: true);
}

/**
 * Ответы провайдера по запросу расшифровки: результатом приходит текст,
 * а не файл.
 */
function fakeTranscriptionResponses(string $status = 'COMPLETED', mixed $result = null): void
{
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => $status]),
        'queue.fal.test/*/requests/*' => Http::response($result ?? [
            'text' => '  Здравствуйте, это расшифровка.  ',
            'chunks' => [['speaker' => 'speaker_0', 'text' => 'Здравствуйте']],
        ]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-asr', 'status' => 'IN_QUEUE']),
    ]);
}

/**
 * Модель расшифровки с наценкой 100% и ценой минуты в 60 ₽: полторы минуты
 * записи дают удержание в 180 ₽.
 */
function transcriptionModel(): AudioModel
{
    return AudioModel::factory()->transcription()->create([
        'markup_percent' => 100,
        'provider_unit_price' => 6_000_000,
    ]);
}

/**
 * Запуск расшифровки от имени аккаунта с балансом.
 */
function startTranscription(
    ?UploadedFile $record = null,
    ?AudioModel $model = null,
    ?User $user = null,
): AudioTranscriptionOutcome {
    $model ??= transcriptionModel();
    $user ??= User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            sourceFile: $record ?? transcriptionUpload(),
        ),
    );

    return new AudioTranscriptionOutcome($user, $result);
}

/**
 * Аккаунт и итог его запуска: тестам нужны оба, а кортежей проект
 * не использует.
 */
final class AudioTranscriptionOutcome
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
 * Расшифровка, запрос по которой провайдер уже принял.
 */
function runningTranscription(): AudioGeneration
{
    $generation = startTranscription()->generation();
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-asr';
    $generation->started_at = now();
    $generation->save();

    return $generation;
}

test('запуск читает длительность записи, удерживает цену по ней и ставит задачу', function (): void {
    $outcome = startTranscription();
    $generation = $outcome->generation();
    $hold = $generation->activeHold();

    expect($outcome->result->isStarted)->toBeTrue()
        ->and($generation->status)->toBe(MediaGenerationStatus::Queued)
        ->and($generation->duration_seconds)->toBe(90)
        ->and($generation->prompt)->toBe('')
        ->and($generation->prompt_characters)->toBe(0)
        ->and($generation->audio_voice_id)->toBeNull()
        ->and($generation->held_amount)->toBe(180_00)
        ->and($hold?->type)->toBe(BalanceOperationType::Hold)
        ->and($hold?->status)->toBe(BalanceOperationStatus::Active)
        ->and($hold?->amount)->toBe(180_00);

    RunAudioGeneration::assertPushed(
        fn (RunAudioGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
});

test('загруженная запись сохраняется вместе с генерацией', function (): void {
    $generation = startTranscription()->generation();

    $media = $generation->sourceAudio();

    expect($media)->not->toBeNull()
        ->and($media?->disk)->toBe('s3')
        ->and($media?->collection_name)->toBe(AudioGeneration::SOURCE_COLLECTION)
        ->and($generation->resultAudio())->toBeNull();
});

test('нечитаемая запись не создаёт ни генерации, ни удержания', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'битая').'.mp3';
    file_put_contents($path, 'это не аудио');

    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: transcriptionModel()->id,
            sourceFile: new UploadedFile(path: $path, originalName: 'запись.mp3', test: true),
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::SourceAudioUnreadable)
        ->and(AudioGeneration::query()->count())->toBe(0)
        ->and($user->refresh()->balance)->toBe(1_000_000)
        ->and($user->balanceOperations()->count())->toBe(0);

    @unlink($path);
});

test('расшифровка без записи не запускается', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(audioModelId: transcriptionModel()->id),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::SourceFileMissing)
        ->and(AudioGeneration::query()->count())->toBe(0);
});

test('нехватка баланса расшифровку не запускает', function (): void {
    $outcome = startTranscription(user: User::factory()->create(['balance' => 100_00]));

    expect($outcome->result->isStarted)->toBeFalse()
        ->and($outcome->result->refusalReason)->toBe(MediaGenerationRefusalReason::InsufficientFunds)
        ->and($outcome->result->shortfallAmount)->toBe(80_00)
        ->and(AudioGeneration::query()->count())->toBe(0);
});

test('запись уходит провайдеру содержимым своего поля, без текста и без имени файла', function (): void {
    fakeTranscriptionResponses();

    $generation = startTranscription()->generation();

    app(RunAudioGeneration::class)->handle($generation->id);

    $body = [];

    Http::recorded(function (Request $request) use (&$body): bool {
        if ($request->method() === 'POST' && ! str_contains($request->url(), '/requests/')) {
            $body = $request->data();
        }

        return true;
    });

    expect($body)->toHaveKey('audio_url')
        ->and($body)->not->toHaveKey('prompt')
        ->and($body)->not->toHaveKey('text')
        ->and($body['audio_url'])->toStartWith('data:')
        ->and($body['audio_url'])->not->toContain('запись.mp3')
        ->and($generation->refresh()->provider_request_id)->toBe('req-asr');
});

test('готовый ответ сохраняет текст, закрывает удержание и списывает цену', function (): void {
    fakeTranscriptionResponses();

    $generation = runningTranscription();
    $user = $generation->user;

    app(PollAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->transcript)->toBe('Здравствуйте, это расшифровка.')
        ->and($generation->hasTranscript())->toBeTrue()
        ->and($generation->hasResult())->toBeFalse()
        ->and($generation->resultAudio())->toBeNull()
        ->and($generation->provider_cost)->toBe(90_00)
        ->and($generation->charged_amount)->toBe(180_00)
        ->and($generation->finished_at)->not->toBeNull()
        ->and($generation->activeHold())->toBeNull()
        ->and($user->refresh()->balance)->toBe(1_000_000 - 180_00);
});

test('повторное завершение расшифровки денег второй раз не двигает', function (): void {
    fakeTranscriptionResponses();

    $generation = runningTranscription();
    $user = $generation->user;

    app(PollAudioGeneration::class)->handle($generation->id);
    app(PollAudioGeneration::class)->handle($generation->id);

    $charges = $user->balanceOperations()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Charge)
        ->count();

    expect($charges)->toBe(1)
        ->and($user->refresh()->balance)->toBe(1_000_000 - 180_00);
});

test('ответ без текста завершает расшифровку отказом с полным возвратом', function (): void {
    fakeTranscriptionResponses(result: ['chunks' => []]);

    $generation = runningTranscription();
    $user = $generation->user;

    app(PollAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::ProviderError)
        ->and($generation->transcript)->toBeNull()
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->activeHold())->toBeNull()
        ->and($user->refresh()->balance)->toBe(1_000_000);
});

test('удаление расшифровки убирает запись, но сохраняет текст администратору', function (): void {
    fakeTranscriptionResponses();

    $generation = runningTranscription();

    app(PollAudioGeneration::class)->handle($generation->id);

    app(DeleteAudioGeneration::class)->handle($generation->refresh());

    $deleted = AudioGeneration::withTrashed()->findOrFail($generation->id);

    expect($deleted->sourceAudio())->toBeNull()
        ->and($deleted->transcript)->toBe('Здравствуйте, это расшифровка.');
});

test('сторож присмотра возвращает брошенную расшифровку в работу', function (): void {
    Config::set('fal.watch.abandoned_after', 60);
    Config::set('fal.watch.grace', 30);

    // Отметки присмотра у этой записи нет: следившая за ней задача оборвалась.
    $generation = AudioGeneration::factory()->transcription()->running()->create();
    $generation->created_at = now()->subMinutes(5);
    $generation->save();

    $resumed = app(ResumeAbandonedMediaGenerations::class)->handle();

    expect($resumed)->toBe(1)
        ->and(app(MediaGenerationWatch::class)->isWatched(
            kind: MediaGenerationKind::Audio,
            generationId: $generation->id,
        ))->toBeTrue();

    PollAudioGeneration::assertPushed(
        fn (PollAudioGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
});

test('суточная сверка уточняет списание за расшифровку наравне с остальными', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);

    $generation = AudioGeneration::factory()->for($user)->transcription()->succeeded()->create([
        'provider_request_id' => 'req-asr',
        'markup_percent' => 100,
        'charged_amount' => 2_000,
        'finished_at' => now()->subDays(2),
    ]);

    Http::fake([
        'fal.test/v1/models/billing-events*' => Http::response([
            'billing_events' => [['request_id' => 'req-asr', 'cost_estimate_nano_usd' => 200_000_000]],
            'next_cursor' => null,
            'has_more' => false,
        ]),
    ]);

    $result = app(ReconcileMediaCharges::class)->handle();

    $refinement = $user->balanceOperations()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Reconciliation)
        ->first();

    expect($result->reconciledCount)->toBe(1)
        ->and($result->refinedCount)->toBe(1)
        ->and($generation->refresh()->provider_actual_cost)->toBe(2_000)
        ->and($generation->reconciled_at)->not->toBeNull()
        ->and($refinement?->direction)->toBe(BalanceOperationDirection::Minus);
});

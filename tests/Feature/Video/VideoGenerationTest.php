<?php

declare(strict_types=1);

use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Video\CancelVideoGeneration;
use App\Actions\Video\CompleteVideoGeneration;
use App\Actions\Video\DeleteVideoGeneration;
use App\Actions\Video\PollVideoGeneration;
use App\Actions\Video\RunVideoGeneration;
use App\Actions\Video\StartVideoGeneration;
use App\Data\Video\VideoGenerationParameterData;
use App\Data\Video\VideoGenerationRequestData;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationRefusalReason;
use App\Enums\MediaGenerationStatus;
use App\Enums\VideoParameter;
use App\Models\BalanceOperation;
use App\Models\ImageGeneration;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Models\VideoModel;
use App\Support\MediaGenerationLock;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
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
 * Сколько временных файлов скачивания лежит во временном каталоге: после
 * завершения генерации — успешного или отказавшего — их не должно прибавиться.
 */
function temporaryVideoFilesCount(): int
{
    $files = glob(sys_get_temp_dir().'/fal-media-*');

    return $files === false ? 0 : count($files);
}

/**
 * Ответ провайдера по очереди генерации видео. Результат приходит одиночным
 * роликом под ключом `video`, а не списком.
 */
function fakeVideoQueueResponses(
    string $status = 'COMPLETED',
    bool $storageFails = false,
    bool $statusFails = false,
    bool $submitFails = false,
): void {
    Http::fake([
        'queue.fal.test/*/requests/*/status' => $statusFails
            ? Http::response(['detail' => 'gone'], 404)
            : Http::response(['status' => $status]),
        'queue.fal.test/*/requests/*' => Http::response(['video' => ['url' => 'https://storage.fal.test/result.mp4']]),
        'queue.fal.test/*' => $submitFails
            ? Http::response(['detail' => 'bad request'], 422)
            : Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => $storageFails
            ? Http::response('', 500)
            : Http::response(videoBytes()),
    ]);
}

/**
 * Генерация видео в очереди с удержанием под неё.
 */
function queuedVideoGeneration(int $balance = 1_000_000, ?VideoModel $videoModel = null): VideoGeneration
{
    $user = User::factory()->create(['balance' => $balance]);
    $videoModel ??= VideoModel::factory()->create(['markup_percent' => 100]);

    $result = app(StartVideoGeneration::class)->handle(
        user: $user,
        request: new VideoGenerationRequestData(
            videoModelId: $videoModel->id,
            prompt: 'Кот в скафандре летит над городом',
            parameters: [new VideoGenerationParameterData(name: VideoParameter::Duration, value: '5')],
        ),
    );

    return VideoGeneration::query()->findOrFail($result->generationId);
}

/**
 * Сходится ли баланс аккаунта с журналом операций.
 */
function videoBalanceMatchesJournal(User $user, int $initialBalance = 1_000_000): bool
{
    $journal = $user->balanceOperations()
        ->get()
        ->filter(static fn (BalanceOperation $operation): bool => $operation->type->movesBalance())
        ->reduce(static fn (int $sum, BalanceOperation $operation): int => $sum + $operation->signedAmount(), 0);

    return $user->refresh()->balance === $initialBalance + $journal;
}

/**
 * Генерация, запрос по которой провайдер уже принял: опрос начинается с готовой
 * записи, не обращаясь к провайдеру за постановкой в очередь.
 */
function runningVideoGeneration(): VideoGeneration
{
    $generation = queuedVideoGeneration();
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-42';
    $generation->started_at = now();
    $generation->save();

    return $generation;
}

/**
 * Ответы провайдера, в которых указанный шаг обрывается по связи. Число обрывов
 * ограничивается: дальше шаг отвечает как обычно, и видно, что генерация дошла
 * до результата сама.
 */
function fakeVideoConnectionFailure(string $step, ?int $failures = null): void
{
    $attempts = 0;
    $fail = static function () use ($step, $failures, &$attempts): PromiseInterface {
        $attempts++;

        if ($failures === null || $attempts <= $failures) {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }

        return match ($step) {
            'опрос' => Http::response(['status' => 'COMPLETED']),
            'результат' => Http::response(['video' => ['url' => 'https://storage.fal.test/result.mp4']]),
            default => Http::response('содержимое-ролика'),
        };
    };

    Http::fake([
        'queue.fal.test/*/requests/*/status' => $step === 'опрос' ? $fail : Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => $step === 'результат'
            ? $fail
            : Http::response(['video' => ['url' => 'https://storage.fal.test/result.mp4']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => $step === 'скачивание' ? $fail : Http::response(videoBytes()),
    ]);
}

test('запуск удерживает объявленную цену и ставит задачу выполнения в очередь', function (): void {
    $generation = queuedVideoGeneration();

    $hold = $generation->activeHold();

    expect($generation->status)->toBe(MediaGenerationStatus::Queued)
        ->and($generation->duration_seconds)->toBe(5)
        ->and($generation->held_amount)->toBe(10_000)
        ->and($hold)->not->toBeNull()
        ->and($hold?->type)->toBe(BalanceOperationType::Hold)
        ->and($hold?->status)->toBe(BalanceOperationStatus::Active)
        ->and($hold?->amount)->toBe(10_000);

    RunVideoGeneration::assertPushed(
        fn (RunVideoGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
});

test('генерация проходит путь от очереди до готового ролика со списанием по длительности', function (): void {
    fakeVideoQueueResponses();

    $generation = queuedVideoGeneration();
    $user = $generation->user;

    app(RunVideoGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Running)
        ->and($generation->provider_request_id)->toBe('req-42')
        ->and($generation->started_at)->not->toBeNull();

    app(PollVideoGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->finished_at)->not->toBeNull()
        ->and($generation->resultVideo())->not->toBeNull()
        ->and($generation->provider_cost)->toBe(5_000)
        ->and($generation->charged_amount)->toBe(10_000)
        ->and($generation->activeHold())->toBeNull()
        ->and(videoBalanceMatchesJournal($user))->toBeTrue();
});

test('значения параметров уходят провайдеру в форме, объявленной схемой', function (): void {
    fakeVideoQueueResponses();

    $videoModel = VideoModel::factory()->withResolutionMultiplier()->create(['model_code' => 'fal-ai/veo3.1']);
    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartVideoGeneration::class)->handle(
        user: $user,
        request: new VideoGenerationRequestData(
            videoModelId: $videoModel->id,
            prompt: 'Кот в скафандре',
            parameters: [
                new VideoGenerationParameterData(name: VideoParameter::Duration, value: '5'),
                new VideoGenerationParameterData(name: VideoParameter::Resolution, value: '720p'),
            ],
        ),
    );

    app(RunVideoGeneration::class)->handle((int) $result->generationId);

    Http::assertSent(function (Request $request): bool {
        if ($request->url() !== 'https://queue.fal.test/fal-ai/veo3.1') {
            return false;
        }

        return $request['prompt'] === 'Кот в скафандре'
            && $request['duration'] === '5'
            && $request['resolution'] === '720p';
    });
});

test('недоступная модель генерацию не запускает', function (): void {
    $videoModel = VideoModel::factory()->inactive()->create();
    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartVideoGeneration::class)->handle(
        user: $user,
        request: new VideoGenerationRequestData(videoModelId: $videoModel->id, prompt: 'Кот'),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::ModelUnavailable)
        ->and(VideoGeneration::query()->count())->toBe(0);
});

test('нехватка доступного баланса возвращает недостающую сумму', function (): void {
    $videoModel = VideoModel::factory()->create(['markup_percent' => 100]);
    $user = User::factory()->create(['balance' => 4_000]);

    $result = app(StartVideoGeneration::class)->handle(
        user: $user,
        request: new VideoGenerationRequestData(
            videoModelId: $videoModel->id,
            prompt: 'Кот',
            parameters: [new VideoGenerationParameterData(name: VideoParameter::Duration, value: '5')],
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::InsufficientFunds)
        ->and($result->shortfallAmount)->toBe(6_000)
        ->and(VideoGeneration::query()->count())->toBe(0);
});

test('общий предел одновременных генераций считает изображения и видео вместе', function (): void {
    $videoModel = VideoModel::factory()->create(['markup_percent' => 100]);
    $user = User::factory()->create(['balance' => 1_000_000]);

    ImageGeneration::factory()->count(2)->create(['user_id' => $user->id]);
    VideoGeneration::factory()->create(['user_id' => $user->id]);

    $result = app(StartVideoGeneration::class)->handle(
        user: $user,
        request: new VideoGenerationRequestData(
            videoModelId: $videoModel->id,
            prompt: 'Кот',
            parameters: [new VideoGenerationParameterData(name: VideoParameter::Duration, value: '5')],
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::ConcurrencyLimit)
        ->and($result->pendingCount)->toBe(User::MAX_PENDING_GENERATIONS);
});

test('режим с исходным файлом без него генерацию не запускает', function (): void {
    $videoModel = VideoModel::factory()->imageToVideo()->create();
    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartVideoGeneration::class)->handle(
        user: $user,
        request: new VideoGenerationRequestData(
            videoModelId: $videoModel->id,
            prompt: 'Оживи',
            parameters: [new VideoGenerationParameterData(name: VideoParameter::Duration, value: '5')],
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::SourceFileMissing);
});

test('длительность модели без такого параметра читается из загруженного ролика', function (): void {
    Process::fake(['*' => Process::result(output: '6.400000')]);

    $videoModel = VideoModel::factory()->videoToVideo()->withoutDuration()->create(['markup_percent' => 100]);
    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartVideoGeneration::class)->handle(
        user: $user,
        request: new VideoGenerationRequestData(
            videoModelId: $videoModel->id,
            prompt: 'Перекрась машину',
            sourceFile: UploadedFile::fake()->create(name: 'source.mp4', kilobytes: 64, mimeType: 'video/mp4'),
        ),
    );

    $generation = VideoGeneration::query()->findOrFail($result->generationId);

    expect($result->isStarted)->toBeTrue()
        ->and($generation->duration_seconds)->toBe(7)
        ->and($generation->held_amount)->toBe(14_000)
        ->and($generation->sourceFile())->not->toBeNull();

    Process::assertRan(fn (PendingProcess $process): bool => in_array(
        needle: 'ffprobe',
        haystack: (array) $process->command,
        strict: true,
    ));
});

test('нечитаемая длительность исходного ролика генерацию не запускает', function (): void {
    Process::fake(['*' => Process::result(output: 'N/A', exitCode: 1)]);

    $videoModel = VideoModel::factory()->videoToVideo()->withoutDuration()->create();
    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartVideoGeneration::class)->handle(
        user: $user,
        request: new VideoGenerationRequestData(
            videoModelId: $videoModel->id,
            prompt: 'Перекрась машину',
            sourceFile: UploadedFile::fake()->create(name: 'source.mp4', kilobytes: 64, mimeType: 'video/mp4'),
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::ModelUnavailable)
        ->and(VideoGeneration::query()->count())->toBe(0);
});

test('ролик прикрепляется из скачанного файла и временных файлов после себя не оставляет', function (): void {
    fakeVideoQueueResponses();

    $before = temporaryVideoFilesCount();
    $generation = queuedVideoGeneration();

    app(RunVideoGeneration::class)->handle($generation->id);
    app(PollVideoGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->resultVideo()?->size)->toBeGreaterThan(0)
        ->and(temporaryVideoFilesCount())->toBe($before);
});

test('обрыв связи с провайдером генерацию не завершает, а переносит опрос', function (string $step): void {
    $before = temporaryVideoFilesCount();
    $generation = runningVideoGeneration();

    fakeVideoConnectionFailure($step);

    app(PollVideoGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Running)
        ->and($generation->failure_reason)->toBeNull()
        ->and($generation->resultVideo())->toBeNull()
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->activeHold())->not->toBeNull()
        ->and(temporaryVideoFilesCount())->toBe($before)
        ->and(videoBalanceMatchesJournal($generation->user))->toBeTrue();

    PollVideoGeneration::assertPushed(
        fn (PollVideoGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
})->with([
    'опрос статуса' => 'опрос',
    'чтение результата' => 'результат',
    'скачивание файла' => 'скачивание',
]);

test('восстановившаяся связь доводит генерацию до готового ролика', function (): void {
    $generation = runningVideoGeneration();

    fakeVideoConnectionFailure(step: 'опрос', failures: 1);

    app(PollVideoGeneration::class)->handle($generation->id);

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Running);

    app(PollVideoGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->resultVideo())->not->toBeNull()
        ->and($generation->charged_amount)->toBe(10_000)
        ->and($generation->activeHold())->toBeNull()
        ->and(videoBalanceMatchesJournal($generation->user))->toBeTrue();
});

test('отказ провайдера возвращает удержание целиком и списания не делает', function (
    string $case,
    MediaGenerationFailureReason $reason,
): void {
    match ($case) {
        'постановка' => fakeVideoQueueResponses(submitFails: true),
        'опрос' => fakeVideoQueueResponses(statusFails: true),
        'скачивание' => fakeVideoQueueResponses(storageFails: true),
        default => fakeVideoQueueResponses(),
    };

    $generation = queuedVideoGeneration();
    $user = $generation->user;

    app(RunVideoGeneration::class)->handle($generation->id);

    if ($case !== 'постановка') {
        app(PollVideoGeneration::class)->handle($generation->id);
    }

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe($reason)
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->activeHold())->toBeNull()
        ->and($user->refresh()->balance)->toBe(1_000_000)
        ->and(videoBalanceMatchesJournal($user))->toBeTrue();
})->with([
    'провайдер отказал в постановке' => ['постановка', MediaGenerationFailureReason::ProviderError],
    'провайдер ответил ошибкой на опрос' => ['опрос', MediaGenerationFailureReason::ProviderError],
    'ролик не скачался' => ['скачивание', MediaGenerationFailureReason::ProviderError],
]);

test('выполняющаяся генерация без подтверждённого запроса завершается отказом с полным возвратом', function (): void {
    $generation = queuedVideoGeneration();
    $generation->status = MediaGenerationStatus::Running;
    $generation->started_at = now();
    $generation->save();

    app(PollVideoGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::ProviderError)
        ->and($generation->activeHold())->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(1_000_000)
        ->and(videoBalanceMatchesJournal($generation->user))->toBeTrue();
});

test('недоступность прокси возвращает удержание целиком', function (): void {
    Config::set('fal.proxy', '');

    $generation = queuedVideoGeneration();

    app(RunVideoGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::ProxyUnavailable)
        ->and($generation->user->refresh()->balance)->toBe(1_000_000);
});

test('истёкшее удержание переводит генерацию в отказ с полным возвратом', function (): void {
    fakeVideoQueueResponses(status: 'IN_PROGRESS');

    $generation = queuedVideoGeneration();

    app(RunVideoGeneration::class)->handle($generation->id);

    $this->travel(121)->minutes();

    app(PollVideoGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::HoldExpired)
        ->and($generation->user->refresh()->balance)->toBe(1_000_000);
});

test('генерация в очереди отменяется с полным возвратом, а начатая — нет', function (): void {
    fakeVideoQueueResponses(status: 'IN_PROGRESS');

    $generation = queuedVideoGeneration();

    expect(app(CancelVideoGeneration::class)->handle($generation->id))->toBeTrue();

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Cancelled)
        ->and($generation->activeHold())->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(1_000_000);

    $running = queuedVideoGeneration();
    app(RunVideoGeneration::class)->handle($running->id);

    expect(app(CancelVideoGeneration::class)->handle($running->id))->toBeFalse()
        ->and($running->refresh()->status)->toBe(MediaGenerationStatus::Running);
});

test('удаление убирает файлы, оставляя запись и списание', function (): void {
    fakeVideoQueueResponses();

    $generation = queuedVideoGeneration();

    app(RunVideoGeneration::class)->handle($generation->id);
    app(PollVideoGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->resultVideo())->not->toBeNull();

    app(DeleteVideoGeneration::class)->handle($generation);

    $deleted = VideoGeneration::query()->withTrashed()->findOrFail($generation->id);

    expect($deleted->deleted_at)->not->toBeNull()
        ->and($deleted->resultVideo())->toBeNull()
        ->and($deleted->charged_amount)->toBe(10_000)
        ->and($deleted->balanceOperations()->count())->toBeGreaterThan(0);
});

test('расширение файла результата берётся из содержимого, а не из адреса провайдера', function (): void {
    // Адрес обещает webm, а отдан mp4: под именем файла ролик скачивает
    // пользователь, и его же наследует копия исходного файла.
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['video' => ['url' => 'https://storage.fal.test/result.webm']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response(videoBytes()),
    ]);

    $generation = queuedVideoGeneration();

    app(RunVideoGeneration::class)->handle($generation->id);
    app(CompleteVideoGeneration::class)->handle($generation->id);

    $media = $generation->refresh()->getMedia(VideoGeneration::RESULT_COLLECTION)->first();

    expect($media?->file_name)->toBe('result.mp4')
        ->and($media?->mime_type)->toBe('video/mp4');
});

test('незнакомый тип файла результата оставляет запасное расширение', function (): void {
    // Настоящий ролик в контейнере, которого приложение не знает: формата оно
    // не обещает, поэтому готового результата пользователь не теряет.
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['video' => ['url' => 'https://storage.fal.test/result.webm']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response(videoBytes(format: 'flv')),
    ]);

    $generation = queuedVideoGeneration();

    app(RunVideoGeneration::class)->handle($generation->id);
    app(CompleteVideoGeneration::class)->handle($generation->id);

    expect($generation->refresh()->getMedia(VideoGeneration::RESULT_COLLECTION)->first()?->file_name)
        ->toBe('result.mp4');
});

test('файл результата, роликом не являющийся, не сохраняется и удержание возвращается целиком', function (): void {
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['video' => ['url' => 'https://storage.fal.test/result.mp4']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response(str_repeat('вовсе не ролик ', 100)),
    ]);

    $generation = queuedVideoGeneration();
    $user = $generation->user;
    $temporaryFiles = temporaryVideoFilesCount();

    app(RunVideoGeneration::class)->handle($generation->id);
    app(CompleteVideoGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::DownloadFailed)
        ->and($generation->getMedia(VideoGeneration::RESULT_COLLECTION))->toBeEmpty()
        ->and($generation->charged_amount)->toBeNull()
        ->and($user->refresh()->balance)->toBe(1_000_000)
        ->and(videoBalanceMatchesJournal($user))->toBeTrue()
        ->and(temporaryVideoFilesCount())->toBe($temporaryFiles);
});

test('повторное завершение дважды не списывает', function (): void {
    fakeVideoQueueResponses();

    $generation = queuedVideoGeneration();
    $user = $generation->user;

    app(RunVideoGeneration::class)->handle($generation->id);
    app(CompleteVideoGeneration::class)->handle($generation->id);
    app(CompleteVideoGeneration::class)->handle($generation->id);

    $charges = $user->balanceOperations()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Charge)
        ->count();

    expect($charges)->toBe(1)
        ->and($generation->refresh()->getMedia(VideoGeneration::RESULT_COLLECTION))->toHaveCount(1)
        ->and(videoBalanceMatchesJournal($user))->toBeTrue();
});

test('занятая блокировка завершения заставляет опрос выйти, не обращаясь к провайдеру', function (): void {
    fakeVideoQueueResponses();

    $generation = queuedVideoGeneration();

    app(RunVideoGeneration::class)->handle($generation->id);

    $lock = app(MediaGenerationLock::class)->completion(
        kind: MediaGenerationKind::Video,
        generationId: $generation->id,
    );

    expect($lock->get())->toBeTrue();

    Http::fake(['*' => fn (): never => throw new RuntimeException('Провайдера трогать нельзя.')]);

    app(CompleteVideoGeneration::class)->handle($generation->id);

    $lock->release();

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Running)
        ->and($generation->getMedia(VideoGeneration::RESULT_COLLECTION))->toBeEmpty();
});

test('генерация со снятым по сроку удержанием не доводится до списания', function (): void {
    fakeVideoQueueResponses();

    $generation = queuedVideoGeneration();

    app(RunVideoGeneration::class)->handle($generation->id);

    BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->where(column: 'status', operator: '=', value: BalanceOperationStatus::Active)
        ->update(['expires_at' => now()->subMinute()]);

    expect(app(CloseExpiredHolds::class)->handle())->toBe(1);

    app(CompleteVideoGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::HoldExpired)
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(1_000_000)
        ->and(videoBalanceMatchesJournal($generation->user))->toBeTrue();
});

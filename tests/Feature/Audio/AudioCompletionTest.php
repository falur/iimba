<?php

declare(strict_types=1);

use App\Actions\Audio\CancelAudioGeneration;
use App\Actions\Audio\CompleteAudioGeneration;
use App\Actions\Audio\DeleteAudioGeneration;
use App\Actions\Audio\PollAudioGeneration;
use App\Actions\Audio\RunAudioGeneration;
use App\Actions\Audio\StartAudioGeneration;
use App\Actions\Billing\CloseExpiredHolds;
use App\Data\Audio\AudioGenerationRequestData;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Models\BalanceOperation;
use App\Models\User;
use App\Support\MediaGenerationLock;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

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
 * Ответы провайдера по готовому запросу генерации аудио.
 */
function fakeCompletedAudioResponses(bool $storageFails = false, bool $resultFails = false): void
{
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => $resultFails
            ? Http::response(['detail' => 'gone'], 404)
            : Http::response(['audio' => ['url' => 'https://storage.fal.test/result.mp3']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => $storageFails
            ? Http::response('', 500)
            : Http::response(audioBytes()),
    ]);
}

/**
 * Генерация озвучки в очереди с удержанием под неё: тысяча знаков по 10 ₽
 * за тысячу и наценка 100% дают удержание в 20 ₽.
 */
function queuedAudioGeneration(int $balance = 1_000_000): AudioGeneration
{
    $user = User::factory()->create(['balance' => $balance]);
    $model = AudioModel::factory()->create(['markup_percent' => 100, 'provider_unit_price' => 1_000_000]);
    $voice = AudioVoice::factory()->for($model, 'audioModel')->create();

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: str_repeat('а', 1000),
            audioVoiceId: $voice->id,
        ),
    );

    return AudioGeneration::query()->findOrFail($result->generationId);
}

/**
 * Генерация, запрос по которой провайдер уже принял.
 */
function runningAudioGeneration(): AudioGeneration
{
    $generation = queuedAudioGeneration();
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-42';
    $generation->started_at = now();
    $generation->save();

    return $generation;
}

/**
 * Сходится ли баланс аккаунта с журналом операций.
 */
function audioBalanceMatchesJournal(User $user, int $initialBalance = 1_000_000): bool
{
    $journal = $user->balanceOperations()
        ->get()
        ->filter(static fn (BalanceOperation $operation): bool => $operation->type->movesBalance())
        ->reduce(static fn (int $sum, BalanceOperation $operation): int => $sum + $operation->signedAmount(), 0);

    return $user->refresh()->balance === $initialBalance + $journal;
}

test('генерация доходит до готового файла со списанием по объявленной цене', function (): void {
    fakeCompletedAudioResponses();

    $generation = runningAudioGeneration();
    $user = $generation->user;

    app(PollAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->resultAudio())->not->toBeNull()
        ->and($generation->hasResult())->toBeTrue()
        ->and($generation->provider_cost)->toBe(10_00)
        ->and($generation->charged_amount)->toBe(20_00)
        ->and($generation->finished_at)->not->toBeNull()
        ->and($generation->activeHold())->toBeNull()
        ->and($user->refresh()->balance)->toBe(1_000_000 - 20_00)
        ->and(audioBalanceMatchesJournal($user))->toBeTrue();
});

test('результат сохраняется в mp3 и раздаётся постоянной ссылкой', function (): void {
    fakeCompletedAudioResponses();

    $generation = runningAudioGeneration();

    app(PollAudioGeneration::class)->handle($generation->id);

    $media = $generation->refresh()->resultAudio();

    expect($media?->file_name)->toBe('result.mp3')
        ->and($media?->disk)->toBe('s3')
        ->and($media?->getFullUrl())->toContain('result.mp3');
});

test('результат в чужом формате сохраняется перекодированным в mp3', function (): void {
    $wav = audioResultWav();

    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/result.wav']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response((string) file_get_contents($wav)),
    ]);

    $generation = runningAudioGeneration();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $media = $generation->refresh()->resultAudio();

    unlink($wav);

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($media?->file_name)->toBe('result.mp3')
        ->and($media?->mime_type)->toBe('audio/mpeg')
        // Карточка раздела обещает файл mp3: WAV под его именем — не он.
        ->and(storedMediaFormat($media))->toBe('mp3');
});

test('готовый mp3 перекодированием не трогается', function (): void {
    $contents = audioBytes();

    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/result.mp3']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response($contents),
    ]);

    $generation = runningAudioGeneration();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $media = $generation->refresh()->resultAudio();

    // Перекодирование ухудшает звук, поэтому готовый mp3 сохраняется как есть.
    expect($media)->not->toBeNull()
        ->and(Storage::disk($media->disk)->get($media->getPathRelativeToRoot()))->toBe($contents);
});

test('нечитаемый файл результата не сохраняется, а генерация завершается отказом с полным возвратом', function (): void {
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/result.mp3']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        // Код ответа и размер тела в порядке, но медиафайла в теле нет:
        // так выглядит страница ошибки хранилища и оборванная загрузка.
        'storage.fal.test/*' => Http::response(str_repeat('вовсе не звук ', 100)),
    ]);

    $generation = runningAudioGeneration();
    $user = $generation->user;

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::DownloadFailed)
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->resultAudio())->toBeNull()
        ->and($user->refresh()->balance)->toBe(1_000_000)
        ->and(audioBalanceMatchesJournal($user))->toBeTrue();
});

test('списание идёт одной операцией и повторное завершение денег не двигает', function (): void {
    fakeCompletedAudioResponses();

    $generation = runningAudioGeneration();
    $user = $generation->user;

    app(CompleteAudioGeneration::class)->handle($generation->id);
    app(CompleteAudioGeneration::class)->handle($generation->id);

    $charges = $user->balanceOperations()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Charge)
        ->get();

    expect($charges)->toHaveCount(1)
        ->and($charges[0]->amount)->toBe(20_00)
        ->and($user->refresh()->balance)->toBe(1_000_000 - 20_00);
});

test('не получивший блокировку опрос к провайдеру не ходит', function (): void {
    Http::fake();

    $generation = runningAudioGeneration();

    $lock = app(MediaGenerationLock::class)->completion(
        kind: MediaGenerationKind::Audio,
        generationId: $generation->id,
    );
    $lock->get();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    Http::assertNothingSent();

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Running);

    $lock->release();
});

test('несостоявшееся скачивание завершает генерацию отказом с полным возвратом', function (): void {
    fakeCompletedAudioResponses(storageFails: true);

    $generation = runningAudioGeneration();
    $user = $generation->user;

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::ProviderError)
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->resultAudio())->toBeNull()
        ->and($user->refresh()->balance)->toBe(1_000_000)
        ->and(audioBalanceMatchesJournal($user))->toBeTrue();
});

test('ошибка провайдера на запросе результата завершает генерацию отказом', function (): void {
    fakeCompletedAudioResponses(resultFails: true);

    $generation = runningAudioGeneration();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->user->refresh()->balance)->toBe(1_000_000);
});

test('отмена генерации в очереди возвращает удержание целиком', function (): void {
    $generation = queuedAudioGeneration();
    $user = $generation->user;

    $cancelled = app(CancelAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($cancelled)->toBeTrue()
        ->and($generation->status)->toBe(MediaGenerationStatus::Cancelled)
        ->and($generation->finished_at)->not->toBeNull()
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->activeHold())->toBeNull()
        ->and($user->refresh()->balance)->toBe(1_000_000)
        ->and($user->availableBalance())->toBe(1_000_000);
});

test('выполняющуюся генерацию отменить нельзя', function (): void {
    $generation = runningAudioGeneration();

    $cancelled = app(CancelAudioGeneration::class)->handle($generation->id);

    expect($cancelled)->toBeFalse()
        ->and($generation->refresh()->status)->toBe(MediaGenerationStatus::Running)
        ->and($generation->activeHold())->not->toBeNull();
});

test('удаление убирает файл и запись из истории, а списание сохраняет', function (): void {
    fakeCompletedAudioResponses();

    $generation = runningAudioGeneration();
    app(PollAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $user = $generation->user;

    app(DeleteAudioGeneration::class)->handle($generation);

    $trashed = AudioGeneration::withTrashed()->findOrFail($generation->id);

    expect(AudioGeneration::query()->whereKey($generation->id)->exists())->toBeFalse()
        ->and($trashed->resultAudio())->toBeNull()
        ->and($trashed->charged_amount)->toBe(20_00)
        ->and($user->balanceOperations()
            ->where(column: 'type', operator: '=', value: BalanceOperationType::Charge)
            ->count())->toBe(1);
});

test('удержание под генерацию не даёт потратить те же средства дважды', function (): void {
    $generation = queuedAudioGeneration();
    $user = $generation->user;
    $hold = $generation->activeHold();

    expect($hold?->status)->toBe(BalanceOperationStatus::Active)
        ->and($user->availableBalance())->toBe(1_000_000 - 20_00)
        ->and($user->refresh()->balance)->toBe(1_000_000);
});

test('генерация со снятым по сроку удержанием до списания не доходит', function (): void {
    fakeCompletedAudioResponses();

    $generation = runningAudioGeneration();
    $user = $generation->user;

    BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->where(column: 'status', operator: '=', value: BalanceOperationStatus::Active)
        ->update(['expires_at' => now()->subMinute()]);

    expect(app(CloseExpiredHolds::class)->handle())->toBe(1);

    app(PollAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::HoldExpired)
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->resultAudio())->toBeNull()
        ->and($user->refresh()->balance)->toBe(1_000_000)
        ->and($user->availableBalance())->toBe(1_000_000)
        ->and(BalanceOperation::query()->where(column: 'type', operator: '=', value: BalanceOperationType::Charge)->count())->toBe(0)
        ->and(audioBalanceMatchesJournal($user))->toBeTrue();
});

test('завершение генерации со снятым удержанием списания не делает даже в обход опроса', function (): void {
    fakeCompletedAudioResponses();

    $generation = runningAudioGeneration();

    BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->where(column: 'status', operator: '=', value: BalanceOperationStatus::Active)
        ->update(['expires_at' => now()->subMinute()]);

    app(CloseExpiredHolds::class)->handle();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::HoldExpired)
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(1_000_000);
});

test('генерация со снятым по сроку удержанием к провайдеру не уходит', function (): void {
    fakeCompletedAudioResponses();

    $generation = queuedAudioGeneration();

    BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->where(column: 'status', operator: '=', value: BalanceOperationStatus::Active)
        ->update(['expires_at' => now()->subMinute()]);

    app(CloseExpiredHolds::class)->handle();

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::HoldExpired)
        ->and($generation->provider_request_id)->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(1_000_000);

    Http::assertNothingSent();
});

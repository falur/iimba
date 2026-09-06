<?php

declare(strict_types=1);

use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Image\CompleteImageGeneration;
use App\Actions\Image\DeleteImageGeneration;
use App\Actions\Image\PollImageGeneration;
use App\Actions\Image\RunImageGeneration;
use App\Actions\Image\StartImageGeneration;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageGenerationRequestData;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\ImageGenerationFailureReason;
use App\Enums\ImageGenerationStatus;
use App\Enums\ImageParameter;
use App\Models\BalanceOperation;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\User;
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
    Config::set('billing.image_hold_lifetime_minutes', 120);

    Http::preventStrayRequests();
});

/**
 * Генерация в очереди с удержанием под неё.
 */
function queuedGeneration(int $balance = 100_000, ?ImageModel $imageModel = null, int $imagesCount = 1): ImageGeneration
{
    $user = User::factory()->create(['balance' => $balance]);
    $imageModel ??= ImageModel::factory()->create([
        'model_code' => 'fal-ai/nano-banana-2',
        'markup_percent' => 100,
    ]);

    $result = app(StartImageGeneration::class)->handle(
        user: $user,
        request: new ImageGenerationRequestData(
            imageModelId: $imageModel->id,
            prompt: 'Кот в скафандре',
            parameters: [new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: 'square_hd')],
            imagesCount: $imagesCount,
        ),
    );

    return ImageGeneration::query()->findOrFail($result->generationId);
}

/**
 * Сходится ли баланс аккаунта с журналом операций: начальный баланс задан
 * фабрикой, а журнал двигает его записями пополнений, списаний и корректировок.
 */
function balanceMatchesJournal(User $user, int $initialBalance = 100_000): bool
{
    $journal = $user->balanceOperations()
        ->get()
        ->filter(static fn (BalanceOperation $operation): bool => $operation->type->movesBalance())
        ->reduce(static fn (int $sum, BalanceOperation $operation): int => $sum + $operation->signedAmount(), 0);

    return $user->refresh()->balance === $initialBalance + $journal;
}

/**
 * Ответ провайдера с изображениями результата.
 *
 * @param  array<int, array<string, mixed>>  $images
 */
function fakeQueueResponses(string $status = 'COMPLETED', array $images = [], bool $storageFails = false, bool $statusFails = false): void
{
    Http::fake([
        'queue.fal.test/*/requests/*/status' => $statusFails
            ? Http::response(['detail' => 'gone'], 404)
            : Http::response(['status' => $status]),
        'queue.fal.test/*/requests/*' => Http::response(['images' => $images === [] ? [
            ['url' => 'https://storage.fal.test/result.png', 'width' => 1024, 'height' => 1024],
        ] : $images]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => $storageFails ? Http::response('', 500) : Http::response('содержимое-изображения'),
    ]);
}

test('запуск ставит задачу выполнения в очередь', function (): void {
    $generation = queuedGeneration();

    expect($generation->status)->toBe(ImageGenerationStatus::Queued);

    RunImageGeneration::assertPushed(
        fn (RunImageGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
});

test('генерация проходит путь от очереди до готового результата', function (): void {
    fakeQueueResponses();

    $generation = queuedGeneration();
    $user = $generation->user;

    app(RunImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(ImageGenerationStatus::Running)
        ->and($generation->provider_request_id)->toBe('req-42')
        ->and($generation->started_at)->not->toBeNull();

    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(ImageGenerationStatus::Succeeded)
        ->and($generation->finished_at)->not->toBeNull()
        ->and($generation->resultImages())->toHaveCount(1)
        ->and($generation->provider_cost)->toBe(400)
        ->and($generation->charged_amount)->toBe(800)
        ->and($generation->activeHold())->toBeNull()
        ->and($user->refresh()->balance)->toBe(100_000 - 800)
        ->and($user->availableBalance())->toBe(100_000 - 800)
        ->and(balanceMatchesJournal($user))->toBeTrue();
});

test('незавершённый запрос переставляет опрос на потом', function (): void {
    fakeQueueResponses(status: 'IN_PROGRESS');

    $generation = queuedGeneration();

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    expect($generation->refresh()->status)->toBe(ImageGenerationStatus::Running);

    PollImageGeneration::assertPushed(
        fn (PollImageGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
});

test('отменённая до старта генерация запроса провайдеру не отправляет', function (): void {
    Http::fake();

    $generation = queuedGeneration();
    $generation->status = ImageGenerationStatus::Cancelled;
    $generation->save();

    app(RunImageGeneration::class)->handle($generation->id);

    expect($generation->refresh()->status)->toBe(ImageGenerationStatus::Cancelled)
        ->and($generation->provider_request_id)->toBeNull();

    Http::assertNothingSent();
});

test('удалённая генерация завершает задачу без ошибки', function (): void {
    Http::fake();

    $generation = queuedGeneration();
    $generation->delete();

    app(RunImageGeneration::class)->handle($generation->id);

    expect(ImageGeneration::query()->withTrashed()->findOrFail($generation->id)->status)
        ->toBe(ImageGenerationStatus::Queued);

    Http::assertNothingSent();
    PollImageGeneration::assertNotPushed();
});

test('отказ провайдера при постановке в очередь возвращает удержание целиком', function (): void {
    Http::fake(['queue.fal.test/*' => Http::response(['detail' => 'bad request'], 422)]);

    $generation = queuedGeneration();
    $user = $generation->user;

    app(RunImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(ImageGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(ImageGenerationFailureReason::ProviderError)
        ->and($generation->activeHold())->toBeNull()
        ->and($generation->charged_amount)->toBeNull()
        ->and($user->refresh()->balance)->toBe(100_000)
        ->and($user->availableBalance())->toBe(100_000)
        ->and(balanceMatchesJournal($user))->toBeTrue();
});

test('отказ провайдера при опросе завершает генерацию ошибкой', function (): void {
    fakeQueueResponses(statusFails: true);

    $generation = queuedGeneration();
    app(RunImageGeneration::class)->handle($generation->id);

    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(ImageGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(ImageGenerationFailureReason::ProviderError)
        ->and($generation->user->availableBalance())->toBe(100_000)
        ->and(balanceMatchesJournal($generation->user))->toBeTrue();
});

test('истёкший срок удержания прекращает опрос и переводит генерацию в ошибку', function (): void {
    fakeQueueResponses(status: 'IN_PROGRESS');

    $generation = queuedGeneration();
    app(RunImageGeneration::class)->handle($generation->id);

    $generation->refresh();
    $generation->created_at = now()->subMinutes(121);
    $generation->save();

    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(ImageGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(ImageGenerationFailureReason::HoldExpired)
        ->and($generation->activeHold())->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(100_000)
        ->and(balanceMatchesJournal($generation->user))->toBeTrue();
});

test('несостоявшееся скачивание результата возвращает удержание целиком', function (): void {
    fakeQueueResponses(storageFails: true);

    $generation = queuedGeneration();
    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(ImageGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(ImageGenerationFailureReason::DownloadFailed)
        ->and($generation->resultImages())->toBeEmpty()
        ->and($generation->activeHold())->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(100_000)
        ->and(balanceMatchesJournal($generation->user))->toBeTrue();
});

test('повторная доставка задачи завершения не списывает второй раз', function (): void {
    fakeQueueResponses();

    $generation = queuedGeneration();
    app(RunImageGeneration::class)->handle($generation->id);
    app(CompleteImageGeneration::class)->handle($generation->id);

    $balanceAfterFirst = $generation->user->refresh()->balance;

    app(CompleteImageGeneration::class)->handle($generation->id);

    expect($generation->user->refresh()->balance)->toBe($balanceAfterFirst)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(1)
        ->and($generation->refresh()->resultImages())->toHaveCount(1);
});

test('результат после автоматического возврата удержания списывается без нового удержания', function (): void {
    fakeQueueResponses();

    $generation = queuedGeneration();
    app(RunImageGeneration::class)->handle($generation->id);

    BalanceOperation::query()
        ->where('type', BalanceOperationType::Hold)
        ->where('status', BalanceOperationStatus::Active)
        ->update(['expires_at' => now()->subMinute()]);

    expect(app(CloseExpiredHolds::class)->handle())->toBe(1);

    app(CompleteImageGeneration::class)->handle($generation->id);

    $generation->refresh();
    $user = $generation->user->refresh();

    expect($generation->status)->toBe(ImageGenerationStatus::Succeeded)
        ->and($generation->charged_amount)->toBe(800)
        ->and($user->balance)->toBe(100_000 - 800)
        ->and($user->availableBalance())->toBe(100_000 - 800)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Hold)->count())->toBe(1)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::HoldRelease)->count())->toBe(1)
        ->and(balanceMatchesJournal($user))->toBeTrue();
});

test('списание считается по наценке, сохранённой при запуске, а не по изменившейся после него', function (): void {
    fakeQueueResponses();

    $imageModel = ImageModel::factory()->create([
        'model_code' => 'fal-ai/nano-banana-2',
        'markup_percent' => 100,
    ]);

    $generation = queuedGeneration(imageModel: $imageModel);

    expect($generation->markup_percent)->toBe(100);

    $imageModel->markup_percent = 300;
    $imageModel->save();

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->markup_percent)->toBe(100)
        ->and($generation->provider_cost)->toBe(400)
        ->and($generation->charged_amount)->toBe(800)
        ->and($generation->user->refresh()->balance)->toBe(100_000 - 800)
        ->and(balanceMatchesJournal($generation->user))->toBeTrue();
});

test('меньшее число изображений в ответе списывается по факту', function (): void {
    fakeQueueResponses(images: [
        ['url' => 'https://storage.fal.test/first.png', 'width' => 1024, 'height' => 1024],
    ]);

    $generation = queuedGeneration(imagesCount: 3);

    expect($generation->held_amount)->toBe(2400);

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->charged_amount)->toBe(800)
        ->and($generation->provider_cost)->toBe(400)
        ->and($generation->user->refresh()->balance)->toBe(100_000 - 800)
        ->and(balanceMatchesJournal($generation->user))->toBeTrue();
});

test('модель за мегапиксель списывается по фактическим размерам результата', function (): void {
    fakeQueueResponses(images: [
        ['url' => 'https://storage.fal.test/first.png', 'width' => 2048, 'height' => 1152],
    ]);

    $imageModel = ImageModel::factory()->megapixel()->create([
        'model_code' => 'fal-ai/flux-2-pro',
        'markup_percent' => 100,
    ]);

    $user = User::factory()->create(['balance' => 100_000]);

    $result = app(StartImageGeneration::class)->handle(
        user: $user,
        request: new ImageGenerationRequestData(
            imageModelId: $imageModel->id,
            prompt: 'Кот в скафандре',
            parameters: [
                new ImageGenerationParameterData(name: ImageParameter::AspectRatio, value: '16:9'),
                new ImageGenerationParameterData(name: ImageParameter::Resolution, value: '1K'),
            ],
            imagesCount: 1,
        ),
    );

    $generation = ImageGeneration::query()->findOrFail($result->generationId);

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->held_amount)->toBe(600)
        ->and($generation->charged_amount)->toBe(1200)
        ->and($generation->provider_cost)->toBe(600)
        ->and($user->refresh()->balance)->toBe(100_000 - 1200)
        ->and(balanceMatchesJournal($user))->toBeTrue();
});

test('результат без размеров списывается по размеру из выбранных параметров', function (): void {
    fakeQueueResponses(images: [
        ['url' => 'https://storage.fal.test/first.jpg', 'width' => null, 'height' => null],
    ]);

    $imageModel = ImageModel::factory()->megapixel()->create([
        'model_code' => 'fal-ai/flux-2-pro',
        'markup_percent' => 100,
    ]);

    $user = User::factory()->create(['balance' => 100_000]);

    $result = app(StartImageGeneration::class)->handle(
        user: $user,
        request: new ImageGenerationRequestData(
            imageModelId: $imageModel->id,
            prompt: 'Кот в скафандре',
            parameters: [
                new ImageGenerationParameterData(name: ImageParameter::AspectRatio, value: '16:9'),
                new ImageGenerationParameterData(name: ImageParameter::Resolution, value: '1K'),
            ],
            imagesCount: 1,
        ),
    );

    $generation = ImageGeneration::query()->findOrFail($result->generationId);

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(ImageGenerationStatus::Succeeded)
        ->and($generation->getMedia(ImageGeneration::RESULT_COLLECTION))->toHaveCount(1)
        ->and($generation->charged_amount)->toBe(600)
        ->and($generation->provider_cost)->toBe(300)
        ->and($user->refresh()->balance)->toBe(100_000 - 600)
        ->and(balanceMatchesJournal($user))->toBeTrue();
});

test('размер файла результата берётся из параметров и у модели с ценой вне площади', function (): void {
    fakeQueueResponses(images: [
        ['url' => 'https://storage.fal.test/first.jpg', 'width' => null, 'height' => null],
    ]);

    $imageModel = ImageModel::factory()->create([
        'model_code' => 'openai/gpt-image-2',
        'markup_percent' => 100,
    ]);

    $user = User::factory()->create(['balance' => 100_000]);

    $result = app(StartImageGeneration::class)->handle(
        user: $user,
        request: new ImageGenerationRequestData(
            imageModelId: $imageModel->id,
            prompt: 'Кот в скафандре',
            parameters: [new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: '1024x768')],
            imagesCount: 1,
        ),
    );

    $generation = ImageGeneration::query()->findOrFail($result->generationId);

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $media = $generation->refresh()->getMedia(ImageGeneration::RESULT_COLLECTION)->first();

    expect($generation->status)->toBe(ImageGenerationStatus::Succeeded)
        ->and($media?->getCustomProperty(ImageGeneration::PIXELS_PROPERTY))->toBe(1024 * 768);
});

test('удаление генерации убирает файлы, но сохраняет запись и списание', function (): void {
    fakeQueueResponses();

    $generation = queuedGeneration();
    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();
    $media = $generation->resultImages()->first();

    expect($media)->not->toBeNull();

    app(DeleteImageGeneration::class)->handle($generation);

    expect(ImageGeneration::query()->whereKey($generation->id)->exists())->toBeFalse()
        ->and(ImageGeneration::query()->withTrashed()->whereKey($generation->id)->exists())->toBeTrue()
        ->and($generation->refresh()->resultImages())->toBeEmpty()
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(1);

    Storage::disk('s3')->assertMissing($media?->getPathRelativeToRoot() ?? '');
});

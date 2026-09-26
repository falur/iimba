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
use App\Data\Image\ImageModelParameterData;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\ImageParameter;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Models\BalanceOperation;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\User;
use App\Support\ImagePriceRules;
use App\Support\MediaGenerationLock;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * Сколько временных файлов скачивания лежит во временном каталоге: после
 * завершения генерации — успешного или отказавшего — их не должно прибавиться.
 */
function temporaryMediaFilesCount(): int
{
    $files = glob(sys_get_temp_dir().'/fal-media-*');

    return $files === false ? 0 : count($files);
}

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
function fakeQueueResponses(
    string $status = 'COMPLETED',
    array $images = [],
    bool $storageFails = false,
    bool $statusFails = false,
    ?string $resultContents = null,
): void {
    Http::fake([
        'queue.fal.test/*/requests/*/status' => $statusFails
            ? Http::response(['detail' => 'gone'], 404)
            : Http::response(['status' => $status]),
        'queue.fal.test/*/requests/*' => Http::response(['images' => $images === [] ? [
            ['url' => 'https://storage.fal.test/result.png'],
        ] : $images]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => $storageFails
            ? Http::response('', 500)
            : Http::response($resultContents ?? imageBytes(width: 1024, height: 1024)),
    ]);
}

/**
 * Генерация, запрос по которой провайдер уже принял: опрос начинается с готовой
 * записи, не обращаясь к провайдеру за постановкой в очередь.
 */
function runningGeneration(): ImageGeneration
{
    $generation = queuedGeneration();
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-42';
    $generation->started_at = now();
    $generation->save();

    return $generation;
}

/**
 * Ответы провайдера, в которых указанный шаг обрывается по связи.
 */
function fakeConnectionFailure(string $step): void
{
    $fail = static fn (): never => throw new ConnectionException('cURL error 28: Operation timed out');

    Http::fake([
        'queue.fal.test/*/requests/*/status' => $step === 'опрос' ? $fail : Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => $step === 'результат'
            ? $fail
            : Http::response(['images' => [['url' => 'https://storage.fal.test/result.png']]]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => $step === 'скачивание' ? $fail : Http::response(imageBytes(width: 1024, height: 1024)),
    ]);
}

test('запуск ставит задачу выполнения в очередь', function (): void {
    $generation = queuedGeneration();

    expect($generation->status)->toBe(MediaGenerationStatus::Queued);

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

    expect($generation->status)->toBe(MediaGenerationStatus::Running)
        ->and($generation->provider_request_id)->toBe('req-42')
        ->and($generation->started_at)->not->toBeNull();

    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->finished_at)->not->toBeNull()
        ->and($generation->resultImages())->toHaveCount(1)
        ->and($generation->provider_cost)->toBe(400)
        ->and($generation->charged_amount)->toBe(800)
        ->and($generation->activeHold())->toBeNull()
        ->and($user->refresh()->balance)->toBe(100_000 - 800)
        ->and($user->availableBalance())->toBe(100_000 - 800)
        ->and(balanceMatchesJournal($user))->toBeTrue();
});

test('провайдеру уходит явная пара сторон вместо пресета', function (): void {
    fakeQueueResponses();

    $generation = queuedGeneration();

    app(RunImageGeneration::class)->handle($generation->id);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://queue.fal.test/fal-ai/nano-banana-2'
        && $request['image_size'] === ['width' => 1024, 'height' => 1024]);
});

test('незавершённый запрос переставляет опрос на потом', function (): void {
    fakeQueueResponses(status: 'IN_PROGRESS');

    $generation = queuedGeneration();

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Running);

    PollImageGeneration::assertPushed(
        fn (PollImageGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
});

test('отменённая до старта генерация запроса провайдеру не отправляет', function (): void {
    Http::fake();

    $generation = queuedGeneration();
    $generation->status = MediaGenerationStatus::Cancelled;
    $generation->save();

    app(RunImageGeneration::class)->handle($generation->id);

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Cancelled)
        ->and($generation->provider_request_id)->toBeNull();

    Http::assertNothingSent();
});

test('удалённая генерация завершает задачу без ошибки', function (): void {
    Http::fake();

    $generation = queuedGeneration();
    $generation->delete();

    app(RunImageGeneration::class)->handle($generation->id);

    expect(ImageGeneration::query()->withTrashed()->findOrFail($generation->id)->status)
        ->toBe(MediaGenerationStatus::Queued);

    Http::assertNothingSent();
    PollImageGeneration::assertNotPushed();
});

test('отказ провайдера при постановке в очередь возвращает удержание целиком', function (): void {
    Http::fake(['queue.fal.test/*' => Http::response(['detail' => 'bad request'], 422)]);

    $generation = queuedGeneration();
    $user = $generation->user;

    app(RunImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::ProviderError)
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

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::ProviderError)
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

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::HoldExpired)
        ->and($generation->activeHold())->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(100_000)
        ->and(balanceMatchesJournal($generation->user))->toBeTrue();
});

test('результат прикрепляется из скачанного файла и временных файлов после себя не оставляет', function (): void {
    fakeQueueResponses();

    $before = temporaryMediaFilesCount();
    $generation = queuedGeneration();

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->resultImages())->toHaveCount(1)
        ->and($generation->resultImages()[0]->size)->toBeGreaterThan(0)
        ->and(temporaryMediaFilesCount())->toBe($before);
});

test('обрыв связи с провайдером генерацию не завершает, а переносит опрос', function (string $step): void {
    $before = temporaryMediaFilesCount();
    $generation = runningGeneration();

    fakeConnectionFailure($step);

    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Running)
        ->and($generation->failure_reason)->toBeNull()
        ->and($generation->resultImages())->toBeEmpty()
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->activeHold())->not->toBeNull()
        ->and(temporaryMediaFilesCount())->toBe($before)
        ->and(balanceMatchesJournal($generation->user))->toBeTrue();

    PollImageGeneration::assertPushed(
        fn (PollImageGeneration $action, array $parameters): bool => $parameters[0] === $generation->id,
    );
})->with([
    'опрос статуса' => 'опрос',
    'чтение результата' => 'результат',
    'скачивание файла' => 'скачивание',
]);

test('выполняющаяся генерация без подтверждённого запроса завершается отказом с полным возвратом', function (): void {
    $generation = queuedGeneration();
    $generation->status = MediaGenerationStatus::Running;
    $generation->started_at = now();
    $generation->save();

    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::ProviderError)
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

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::ProviderError)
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

test('занятая блокировка завершения заставляет опрос выйти, не обращаясь к провайдеру', function (): void {
    fakeQueueResponses();

    $generation = queuedGeneration();

    app(RunImageGeneration::class)->handle($generation->id);

    $lock = app(MediaGenerationLock::class)->completion(
        kind: MediaGenerationKind::Image,
        generationId: $generation->id,
    );

    expect($lock->get())->toBeTrue();

    Http::fake(['*' => fn (): never => throw new RuntimeException('Провайдера трогать нельзя.')]);

    app(CompleteImageGeneration::class)->handle($generation->id);

    $lock->release();

    expect($generation->refresh()->status)->toBe(MediaGenerationStatus::Running)
        ->and($generation->resultImages())->toBeEmpty();
});

test('результат после автоматического возврата удержания не списывается вовсе', function (): void {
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

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::HoldExpired)
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->resultImages())->toBeEmpty()
        ->and($user->balance)->toBe(100_000)
        ->and($user->availableBalance())->toBe(100_000)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(0)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::HoldRelease)->count())->toBe(1)
        ->and(balanceMatchesJournal($user))->toBeTrue();
});

test('генерация с уже снятым удержанием к провайдеру не уходит', function (): void {
    fakeQueueResponses();

    $generation = queuedGeneration();

    BalanceOperation::query()
        ->where('type', BalanceOperationType::Hold)
        ->where('status', BalanceOperationStatus::Active)
        ->update(['expires_at' => now()->subMinute()]);

    expect(app(CloseExpiredHolds::class)->handle())->toBe(1);

    app(RunImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::HoldExpired)
        ->and($generation->provider_request_id)->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(100_000);

    Http::assertNothingSent();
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
        ['url' => 'https://storage.fal.test/first.png'],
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

test('модель за мегапиксель списывается по фактическому размеру скачанного файла', function (): void {
    // Провайдер вернул не тот размер, который заказан: платить нужно за то,
    // что действительно пришло.
    fakeQueueResponses(
        images: [['url' => 'https://storage.fal.test/first.png']],
        resultContents: imageBytes(width: 2048, height: 1152),
    );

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

    expect($generation->held_amount)->toBe(338)
        ->and($generation->charged_amount)->toBe(1350)
        ->and($generation->provider_cost)->toBe(675)
        ->and($user->refresh()->balance)->toBe(100_000 - 1350)
        ->and(balanceMatchesJournal($user))->toBeTrue();
});

test('изображение, размер которого не читается, списывается по объявленному размеру и пишет предупреждение', function (): void {
    Log::spy();

    // Настоящее изображение в формате, размер которого средствами языка
    // не читается: результат это не отменяет, а списание идёт по объявленному.
    fakeQueueResponses(
        images: [['url' => 'https://storage.fal.test/first.jpg']],
        resultContents: unknownImageBytes(),
    );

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

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->getMedia(ImageGeneration::RESULT_COLLECTION))->toHaveCount(1)
        ->and($generation->charged_amount)->toBe(338)
        ->and($generation->provider_cost)->toBe(169)
        ->and($user->refresh()->balance)->toBe(100_000 - 338)
        ->and(balanceMatchesJournal($user))->toBeTrue();

    Log::shouldHaveReceived('warning')->once();
});

test('расширение файла результата берётся из содержимого, а не из адреса провайдера', function (): void {
    // Адрес обещает jpeg, а отдан png: форму ответа провайдер меняет без
    // предупреждения, и под именем файла его результат скачивает пользователь.
    fakeQueueResponses(
        images: [['url' => 'https://storage.fal.test/first.jpg']],
        resultContents: imageBytes(width: 64, height: 64),
    );

    $generation = queuedGeneration();

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $media = $generation->refresh()->getMedia(ImageGeneration::RESULT_COLLECTION)->first();

    expect($media?->file_name)->toBe('result-1.png')
        ->and($media?->mime_type)->toBe('image/png');
});

test('незнакомый тип файла результата оставляет запасное расширение', function (): void {
    // Настоящее изображение в формате, которого приложение не знает: формата
    // оно не обещает, поэтому готового результата пользователь не теряет.
    fakeQueueResponses(
        images: [['url' => 'https://storage.fal.test/first.webp']],
        resultContents: unknownImageBytes(),
    );

    $generation = queuedGeneration();

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    expect($generation->refresh()->getMedia(ImageGeneration::RESULT_COLLECTION)->first()?->file_name)
        ->toBe('result-1.png');
});

test('файл результата, изображением не являющийся, не сохраняется и удержание возвращается целиком', function (): void {
    fakeQueueResponses(resultContents: str_repeat('вовсе не изображение ', 100));

    $generation = queuedGeneration();
    $user = $generation->user;
    $temporaryFiles = temporaryMediaFilesCount();

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::DownloadFailed)
        ->and($generation->getMedia(ImageGeneration::RESULT_COLLECTION))->toBeEmpty()
        ->and($generation->charged_amount)->toBeNull()
        ->and($generation->activeHold())->toBeNull()
        ->and($user->refresh()->balance)->toBe(100_000)
        ->and(balanceMatchesJournal($user))->toBeTrue()
        ->and(temporaryMediaFilesCount())->toBe($temporaryFiles);
});

test('негодный файл одного изображения отменяет весь результат', function (): void {
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['images' => [
            ['url' => 'https://storage.fal.test/first.png'],
            ['url' => 'https://storage.fal.test/second.png'],
        ]]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/second.png' => Http::response(str_repeat('вовсе не изображение ', 100)),
        'storage.fal.test/*' => Http::response(imageBytes(width: 64, height: 64)),
    ]);

    $generation = queuedGeneration(imagesCount: 2);
    $user = $generation->user;
    $temporaryFiles = temporaryMediaFilesCount();

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::DownloadFailed)
        ->and($generation->getMedia(ImageGeneration::RESULT_COLLECTION))->toBeEmpty()
        ->and($user->refresh()->balance)->toBe(100_000)
        ->and(balanceMatchesJournal($user))->toBeTrue()
        ->and(temporaryMediaFilesCount())->toBe($temporaryFiles);
});

test('площадь скачанного файла сохраняется свойством медиатеки', function (): void {
    fakeQueueResponses(
        images: [['url' => 'https://storage.fal.test/first.jpg']],
        resultContents: imageBytes(width: 1024, height: 768),
    );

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

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($media?->getCustomProperty(ImageGeneration::PIXELS_PROPERTY))->toBe(1024 * 768);
});

test('площадь скачанного файла становится входной при отправке результата на изменение', function (): void {
    fakeQueueResponses(
        images: [['url' => 'https://storage.fal.test/first.png']],
        resultContents: imageBytes(width: 2048, height: 1152),
    );

    $generation = queuedGeneration();

    app(RunImageGeneration::class)->handle($generation->id);
    app(PollImageGeneration::class)->handle($generation->id);

    $editModel = ImageModel::factory()->imageEdit()->create([
        'model_code' => 'fal-ai/flux-2-pro/edit',
        'markup_percent' => 0,
        'price_rule' => app(ImagePriceRules::class)->forModel('fal-ai/flux-2-pro/edit'),
        'provider_billing_unit' => 'processed megapixels',
        'provider_unit_price' => 300_000,
        'parameters' => [new ImageModelParameterData(name: ImageParameter::ImageSize, values: ['1024x1024'])],
    ]);

    $result = app(StartImageGeneration::class)->handle(
        user: $generation->user,
        request: new ImageGenerationRequestData(
            imageModelId: $editModel->id,
            prompt: 'Кот в скафандре',
            parameters: [new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: '1024x1024')],
            imagesCount: 1,
            sourceGenerationId: $generation->id,
        ),
    );

    // Вход 2048 × 1152 и выход 1024 × 1024 дают 3,25 Мп, округляемые вверх
    // до четырёх: первая единица целиком плюс три половины — 2,5 единицы
    // по 0,03 $. Предполагаемая площадь входа 1024 × 1024 дала бы 450 копеек.
    expect(ImageGeneration::query()->findOrFail($result->generationId)->held_amount)->toBe(750);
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

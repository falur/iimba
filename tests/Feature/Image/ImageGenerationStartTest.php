<?php

declare(strict_types=1);

use App\Actions\Image\CancelImageGeneration;
use App\Actions\Image\EstimateImageGenerationPrice;
use App\Actions\Image\StartImageGeneration;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageGenerationRequestData;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\ImageGenerationRefusalReason;
use App\Enums\ImageGenerationStatus;
use App\Enums\ImageParameter;
use App\Models\BalanceOperation;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');

    // Запуск ставит задачу выполнения: здесь проверяется сам запуск,
    // а выполнение генерации покрыто отдельным тестом.
    Queue::fake();
});

/**
 * Аккаунт с балансом в копейках.
 */
function userWithImageBalance(int $balance): User
{
    return User::factory()->create(['balance' => $balance]);
}

/**
 * Ввод запуска генерации.
 *
 * @param  array<int, ImageGenerationParameterData>|null  $parameters
 */
function startRequest(
    ImageModel $imageModel,
    int $imagesCount = 1,
    ?array $parameters = null,
    ?UploadedFile $sourceFile = null,
    ?int $sourceGenerationId = null,
): ImageGenerationRequestData {
    return new ImageGenerationRequestData(
        imageModelId: $imageModel->id,
        prompt: 'Кот в скафандре',
        parameters: $parameters ?? [new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: 'square_hd')],
        imagesCount: $imagesCount,
        sourceFile: $sourceFile,
        sourceGenerationId: $sourceGenerationId,
    );
}

test('удержание равно примерной цене, показанной перед запуском', function (): void {
    $user = userWithImageBalance(100_000);
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);
    $request = startRequest(imageModel: $imageModel, imagesCount: 2);

    $estimatedPrice = app(EstimateImageGenerationPrice::class)->handle(
        imageModel: $imageModel,
        parameters: $request->parameters,
        imagesCount: $request->imagesCount,
    );

    $result = app(StartImageGeneration::class)->handle(user: $user, request: $request);

    $generation = ImageGeneration::query()->findOrFail($result->generationId);
    $hold = $generation->activeHold();

    expect($result->isStarted)->toBeTrue()
        ->and($estimatedPrice)->toBe(1600)
        ->and($result->heldAmount)->toBe($estimatedPrice)
        ->and($generation->held_amount)->toBe($estimatedPrice)
        ->and($generation->status)->toBe(ImageGenerationStatus::Queued)
        ->and($generation->images_count)->toBe(2)
        ->and($generation->prompt)->toBe('Кот в скафандре')
        // Пресет заменён явной парой сторон: от неё идут и запрос провайдеру,
        // и история, и списание.
        ->and($generation->parameterValue(ImageParameter::ImageSize))->toBe('1024x1024')
        ->and($hold?->amount)->toBe($estimatedPrice)
        ->and($hold?->subject_id)->toBe($generation->id)
        ->and($user->refresh()->availableBalance())->toBe(100_000 - $estimatedPrice);
});

test('запуск сохраняет наценку операции: свою у модели, иначе — наценку по умолчанию', function (?int $modelMarkupPercent, ?int $defaultMarkupPercent, int $expected): void {
    if ($defaultMarkupPercent !== null) {
        Setting::factory()->defaultMarkupPercent($defaultMarkupPercent)->create();
    }

    $user = userWithImageBalance(100_000);
    $imageModel = ImageModel::factory()->create(['markup_percent' => $modelMarkupPercent]);

    $result = app(StartImageGeneration::class)->handle(user: $user, request: startRequest($imageModel));

    expect(ImageGeneration::query()->findOrFail($result->generationId)->markup_percent)->toBe($expected);
})->with([
    'наценка модели' => [150, 70, 150],
    'наценка по умолчанию из настроек' => [null, 70, 70],
    'наценка по умолчанию приложения' => [null, null, 100],
]);

test('недоступная модель отказывает и не оставляет ни записи, ни операции', function (ImageModel $imageModel): void {
    $user = userWithImageBalance(100_000);

    $result = app(StartImageGeneration::class)->handle(user: $user, request: startRequest($imageModel));

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(ImageGenerationRefusalReason::ModelUnavailable)
        ->and(ImageGeneration::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0);
})->with([
    'выключена администратором' => fn (): ImageModel => ImageModel::factory()->inactive()->create(),
    'убрана из перечня' => fn (): ImageModel => ImageModel::factory()->unlisted()->create(),
    'не поддерживается приложением' => fn (): ImageModel => ImageModel::factory()->unsupported()->create(),
]);

test('исчерпанный предел одновременных генераций отказывает с числом занятых мест', function (): void {
    $user = userWithImageBalance(100_000);
    $imageModel = ImageModel::factory()->create();

    ImageGeneration::factory()->count(2)->create(['user_id' => $user->id]);
    ImageGeneration::factory()->running()->create(['user_id' => $user->id]);
    ImageGeneration::factory()->succeeded()->create(['user_id' => $user->id]);

    $result = app(StartImageGeneration::class)->handle(user: $user, request: startRequest($imageModel));

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(ImageGenerationRefusalReason::ConcurrencyLimit)
        ->and($result->pendingCount)->toBe(ImageGeneration::MAX_PENDING_PER_USER)
        ->and(ImageGeneration::query()->count())->toBe(4);
});

test('нехватка баланса отказывает с недостающей суммой и не оставляет следов', function (): void {
    $user = userWithImageBalance(500);
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);

    $result = app(StartImageGeneration::class)->handle(user: $user, request: startRequest($imageModel));

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(ImageGenerationRefusalReason::InsufficientFunds)
        ->and($result->shortfallAmount)->toBe(300)
        ->and(ImageGeneration::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0)
        ->and($user->refresh()->balance)->toBe(500);
});

test('генерации соседа не занимают места в пределе', function (): void {
    $user = userWithImageBalance(100_000);
    $stranger = userWithImageBalance(100_000);
    $imageModel = ImageModel::factory()->create();

    ImageGeneration::factory()->count(3)->create(['user_id' => $stranger->id]);

    $result = app(StartImageGeneration::class)->handle(user: $user, request: startRequest($imageModel));

    expect($result->isStarted)->toBeTrue();
});

test('режим изменения без исходного изображения не запускается', function (): void {
    $user = userWithImageBalance(100_000);
    $imageModel = ImageModel::factory()->imageEdit()->create();

    $result = app(StartImageGeneration::class)->handle(user: $user, request: startRequest($imageModel));

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(ImageGenerationRefusalReason::SourceImageMissing)
        ->and(ImageGeneration::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0);
});

test('загруженный файл сохраняется в коллекцию исходного изображения', function (): void {
    $user = userWithImageBalance(100_000);
    $imageModel = ImageModel::factory()->imageEdit()->create();

    $result = app(StartImageGeneration::class)->handle(
        user: $user,
        request: startRequest(imageModel: $imageModel, sourceFile: UploadedFile::fake()->image('моё фото.png')),
    );

    $generation = ImageGeneration::query()->findOrFail($result->generationId);

    expect($result->isStarted)->toBeTrue()
        ->and($generation->sourceImage())->not->toBeNull()
        ->and($generation->sourceImage()?->file_name)->toStartWith('source.')
        ->and($generation->resultImages())->toBeEmpty();
});

test('готовая генерация отправляется на изменение копией своего результата', function (): void {
    $user = userWithImageBalance(100_000);
    $imageModel = ImageModel::factory()->imageEdit()->create();

    $source = ImageGeneration::factory()->succeeded()->create(['user_id' => $user->id]);
    $source->addMedia(UploadedFile::fake()->image('result.png'))->toMediaCollection(ImageGeneration::RESULT_COLLECTION);

    $result = app(StartImageGeneration::class)->handle(
        user: $user,
        request: startRequest(imageModel: $imageModel, sourceGenerationId: $source->id),
    );

    $generation = ImageGeneration::query()->findOrFail($result->generationId);

    expect($generation->sourceImage())->not->toBeNull()
        ->and($generation->sourceImage()?->getKey())->not->toBe($source->resultImages()->first()?->getKey());

    $source->delete();

    expect($generation->refresh()->sourceImage())->not->toBeNull();
});

test('чужая генерация исходным изображением не становится', function (): void {
    $user = userWithImageBalance(100_000);
    $stranger = User::factory()->create();
    $imageModel = ImageModel::factory()->imageEdit()->create();

    $source = ImageGeneration::factory()->succeeded()->create(['user_id' => $stranger->id]);
    $source->addMedia(UploadedFile::fake()->image('result.png'))->toMediaCollection(ImageGeneration::RESULT_COLLECTION);

    $result = app(StartImageGeneration::class)->handle(
        user: $user,
        request: startRequest(imageModel: $imageModel, sourceGenerationId: $source->id),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(ImageGenerationRefusalReason::SourceImageMissing);
});

test('отмена генерации в очереди возвращает удержание целиком', function (): void {
    $user = userWithImageBalance(100_000);
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);

    $result = app(StartImageGeneration::class)->handle(user: $user, request: startRequest($imageModel));
    $generation = ImageGeneration::query()->findOrFail($result->generationId);

    expect(app(CancelImageGeneration::class)->handle($generation->id))->toBeTrue();

    $generation->refresh();
    $user->refresh();

    expect($generation->status)->toBe(ImageGenerationStatus::Cancelled)
        ->and($generation->finished_at)->not->toBeNull()
        ->and($generation->activeHold())->toBeNull()
        ->and($user->availableBalance())->toBe(100_000)
        ->and($user->balance)->toBe(100_000)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(0)
        ->and(BalanceOperation::query()
            ->where('type', BalanceOperationType::Hold)
            ->where('status', BalanceOperationStatus::Closed)
            ->count())->toBe(1);
});

test('начатая генерация уже не отменяется', function (): void {
    $generation = ImageGeneration::factory()->running()->create();

    expect(app(CancelImageGeneration::class)->handle($generation->id))->toBeFalse()
        ->and($generation->refresh()->status)->toBe(ImageGenerationStatus::Running);
});

test('повторная отмена ничего не меняет и второго возврата не создаёт', function (): void {
    $user = userWithImageBalance(100_000);
    $imageModel = ImageModel::factory()->create();

    $result = app(StartImageGeneration::class)->handle(user: $user, request: startRequest($imageModel));
    $generation = ImageGeneration::query()->findOrFail($result->generationId);

    app(CancelImageGeneration::class)->handle($generation->id);

    expect(app(CancelImageGeneration::class)->handle($generation->id))->toBeFalse()
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::HoldRelease)->count())->toBe(1);
});

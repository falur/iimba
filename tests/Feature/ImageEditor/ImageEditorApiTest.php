<?php

declare(strict_types=1);

use App\Actions\Image\ListUserImageGenerations;
use App\Data\Image\ImagePriceRuleData;
use App\Enums\ImageParameter;
use App\Enums\ImagePriceFormula;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');

    // Запуск ставит задачу выполнения: здесь проверяется сам контур,
    // а выполнение генерации покрыто тестами домена изображений.
    Queue::fake();
});

/**
 * Аккаунт с заполненным профилем и балансом в копейках.
 */
function editorUser(int $balance = 100_000): User
{
    return User::factory()->create(['balance' => $balance]);
}

/**
 * Готовая генерация с изображением результата заданных сторон.
 */
function succeededGenerationWithResult(User $user, int $width, int $height, string $prompt = 'Кот в скафандре'): ImageGeneration
{
    $generation = ImageGeneration::factory()->succeeded()->create([
        'user_id' => $user->id,
        'prompt' => $prompt,
    ]);

    $generation->addMedia(UploadedFile::fake()->image('result.png', width: $width, height: $height))
        ->withCustomProperties([
            ImageGeneration::PIXELS_PROPERTY => $width * $height,
            ImageGeneration::WIDTH_PROPERTY => $width,
            ImageGeneration::HEIGHT_PROPERTY => $height,
        ])
        ->toMediaCollection(ImageGeneration::RESULT_COLLECTION);

    return $generation->refresh();
}

/**
 * Тело запроса запуска и оценки цены.
 *
 * @return array<string, mixed>
 */
function editorGenerationPayload(ImageModel $imageModel, int $imagesCount = 1): array
{
    return [
        'imageModelId' => $imageModel->id,
        'prompt' => 'Кот в скафандре',
        'parameters' => [['name' => 'image_size', 'value' => 'square_hd']],
        'imagesCount' => $imagesCount,
    ];
}

test('контур недоступен без входа', function (string $method, string $uri): void {
    $this->json(method: $method, uri: $uri)->assertUnauthorized();
})->with([
    'перечень моделей' => ['GET', '/app/image-editor/image-models?mode=text_to_image'],
    'оценка цены' => ['POST', '/app/image-editor/image-generations/estimate'],
    'список генераций' => ['GET', '/app/image-editor/image-generations'],
    'запуск генерации' => ['POST', '/app/image-editor/image-generations'],
    'статус генерации' => ['GET', '/app/image-editor/image-generations/1'],
]);

test('перечень отдаёт модели режима с параметрами и примерной ценой', function (): void {
    $user = editorUser();
    ImageModel::factory()->create(['name' => 'Быстрая модель', 'markup_percent' => 100]);
    ImageModel::factory()->imageEdit()->create();
    ImageModel::factory()->inactive()->create();

    $response = $this->actingAs($user)
        ->getJson(route('image-editor.image-models', ['mode' => 'text_to_image']))
        ->assertOk()
        ->assertJsonPath('models.0.name', 'Быстрая модель')
        ->assertJsonPath('models.0.estimatedPrice', 800)
        ->assertJsonPath('models.0.maxImages', 4)
        ->assertJsonPath('models.0.parameters.0.name', ImageParameter::ImageSize->value)
        // Подпись параметра приходит с сервера: редактор не заводит
        // собственного перевода имён параметров.
        ->assertJsonPath('models.0.parameters.0.label', ImageParameter::ImageSize->label())
        ->assertJsonPath('models.0.parameters.0.values.0', 'square_hd');

    expect($response->json('models'))->toHaveCount(1);
});

test('перечень с неизвестным режимом не принимается', function (): void {
    $this->actingAs(editorUser())
        ->getJson(route('image-editor.image-models', ['mode' => 'text_to_video']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['mode']);
});

test('оценка отдаёт цену и фактические стороны результата', function (): void {
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);

    $this->actingAs(editorUser())
        ->postJson(route('image-editor.image-generations.estimate'), editorGenerationPayload(imageModel: $imageModel, imagesCount: 2))
        ->assertOk()
        // Пресет `square_hd` — это 1024×1024, и цена объявляется именно за него.
        ->assertJsonPath('estimatedPrice', 1600)
        ->assertJsonPath('resultSize.width', 1024)
        ->assertJsonPath('resultSize.height', 1024);
});

test('оценка считается и с пустым промптом: цена видна до того, как его написали', function (): void {
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);

    $this->actingAs(editorUser())
        ->postJson(route('image-editor.image-generations.estimate'), [
            'imageModelId' => $imageModel->id,
            'prompt' => '',
            'parameters' => [['name' => 'image_size', 'value' => 'square_hd']],
            'imagesCount' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('estimatedPrice', 800);
});

test('оценка считается и без параметров у модели, которая их не принимает', function (): void {
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100, 'parameters' => []]);

    $this->actingAs(editorUser())
        ->postJson(route('image-editor.image-generations.estimate'), [
            'imageModelId' => $imageModel->id,
            'prompt' => 'Кот в скафандре',
            'parameters' => [],
            'imagesCount' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('estimatedPrice', 800);
});

test('оценка по недоступной и несуществующей модели одинаково недоступна', function (?ImageModel $imageModel): void {
    $this->actingAs(editorUser())
        ->postJson(route('image-editor.image-generations.estimate'), [
            'imageModelId' => $imageModel->id ?? 999_999,
            'prompt' => 'Кот в скафандре',
        ])
        ->assertNotFound();
})->with([
    'выключена администратором' => fn (): ImageModel => ImageModel::factory()->inactive()->create(),
    'цену объявить нельзя' => fn (): ImageModel => ImageModel::factory()->withoutPriceRule()->create(),
    'модели нет' => fn (): null => null,
]);

test('оценка без модели не принимается', function (): void {
    $this->actingAs(editorUser())
        ->postJson(route('image-editor.image-generations.estimate'), ['prompt' => 'Кот в скафандре'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['imageModelId']);
});

test('список отдаёт только свои готовые генерации с адресом и сторонами', function (): void {
    $user = editorUser();
    $stranger = editorUser();

    $mine = succeededGenerationWithResult(user: $user, width: 1024, height: 768, prompt: 'Мой кот');
    ImageGeneration::factory()->create(['user_id' => $user->id]);
    ImageGeneration::factory()->failed()->create(['user_id' => $user->id]);
    succeededGenerationWithResult(user: $stranger, width: 512, height: 512, prompt: 'Чужой кот');

    $response = $this->actingAs($user)
        ->getJson(route('image-editor.image-generations.index'))
        ->assertOk()
        ->assertJsonPath('generations.0.id', $mine->id)
        ->assertJsonPath('generations.0.prompt', 'Мой кот')
        ->assertJsonPath('generations.0.status', MediaGenerationStatus::Succeeded->value)
        ->assertJsonPath('generations.0.images.0.width', 1024)
        ->assertJsonPath('generations.0.images.0.height', 768)
        ->assertJsonPath('nextCursor', null);

    expect($response->json('generations'))->toHaveCount(1)
        ->and($response->json('generations.0.images.0.url'))->toBeString()->not->toBeEmpty()
        ->and($response->json('generations.0.modelName'))->toBe($mine->imageModel->displayName());
});

test('список отдаётся страницами по курсору', function (): void {
    $user = editorUser();
    ImageGeneration::factory()->succeeded()->count(ListUserImageGenerations::PER_PAGE + 1)->create(['user_id' => $user->id]);

    $firstPage = $this->actingAs($user)
        ->getJson(route('image-editor.image-generations.index'))
        ->assertOk();

    expect($firstPage->json('generations'))->toHaveCount(ListUserImageGenerations::PER_PAGE)
        ->and($firstPage->json('nextCursor'))->toBeString();

    $secondPage = $this->actingAs($user)
        ->getJson(route('image-editor.image-generations.index', ['cursor' => $firstPage->json('nextCursor')]))
        ->assertOk()
        ->assertJsonPath('nextCursor', null);

    expect($secondPage->json('generations'))->toHaveCount(1)
        // Страницы не пересекаются: курсор продолжает список, а не начинает заново.
        ->and($secondPage->json('generations.0.id'))->not->toBe($firstPage->json('generations.0.id'));
});

test('запуск создаёт запись и удержание теми же правилами, что и раздел изображений', function (): void {
    $user = editorUser(100_000);
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);

    $response = $this->actingAs($user)
        ->postJson(route('image-editor.image-generations.store'), editorGenerationPayload(imageModel: $imageModel, imagesCount: 2))
        ->assertCreated()
        ->assertJsonPath('isStarted', true)
        ->assertJsonPath('refusalReason', null)
        ->assertJsonPath('refusalMessage', null);

    $generation = ImageGeneration::query()->findOrFail($response->json('generationId'));

    expect($generation->belongsToUser($user))->toBeTrue()
        ->and($generation->status)->toBe(MediaGenerationStatus::Queued)
        ->and($generation->images_count)->toBe(2)
        ->and($generation->held_amount)->toBe(1600)
        // Пресет заменён явной парой сторон, как и при запуске из раздела изображений.
        ->and($generation->parameterValue(ImageParameter::ImageSize))->toBe('1024x1024')
        ->and($generation->activeHold()?->amount)->toBe(1600)
        ->and($user->refresh()->availableBalance())->toBe(100_000 - 1600);
});

test('нехватка средств отказывает с недостающей суммой и не оставляет следов', function (): void {
    $user = editorUser(500);
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);

    $this->actingAs($user)
        ->postJson(route('image-editor.image-generations.store'), editorGenerationPayload($imageModel))
        ->assertOk()
        ->assertJsonPath('isStarted', false)
        ->assertJsonPath('refusalReason', 'insufficient_funds')
        ->assertJsonPath('shortfallAmount', 300)
        ->assertJsonPath('refusalMessage', 'Не хватает 3,00 ₽ на балансе. Пополните баланс и повторите запуск.');

    expect(ImageGeneration::query()->count())->toBe(0)
        ->and($user->refresh()->balance)->toBe(500);
});

test('исчерпанный предел одновременных генераций отказывает с числом занятых мест', function (): void {
    $user = editorUser();
    $imageModel = ImageModel::factory()->create();

    ImageGeneration::factory()->count(User::MAX_PENDING_GENERATIONS)->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->postJson(route('image-editor.image-generations.store'), editorGenerationPayload($imageModel))
        ->assertOk()
        ->assertJsonPath('isStarted', false)
        ->assertJsonPath('refusalReason', 'concurrency_limit')
        ->assertJsonPath('pendingCount', User::MAX_PENDING_GENERATIONS)
        ->assertJsonPath('refusalMessage', 'Одновременно выполняется 3 генерации. Дождитесь окончания хотя бы одной.');
});

test('чужая генерация исходным изображением не становится', function (): void {
    $user = editorUser();
    $stranger = editorUser();
    $imageModel = ImageModel::factory()->imageEdit()->create();

    $source = succeededGenerationWithResult(user: $stranger, width: 1024, height: 1024);

    $this->actingAs($user)
        ->postJson(route('image-editor.image-generations.store'), [
            ...editorGenerationPayload($imageModel),
            'sourceGenerationId' => $source->id,
        ])
        ->assertOk()
        ->assertJsonPath('isStarted', false)
        ->assertJsonPath('refusalReason', 'source_file_missing');

    expect(ImageGeneration::query()->where('user_id', $user->id)->count())->toBe(0);
});

test('запуск с неверным вводом не принимается', function (array $payload, string $field): void {
    $imageModel = ImageModel::factory()->singleImage()->create();

    $this->actingAs(editorUser())
        ->postJson(route('image-editor.image-generations.store'), [
            'imageModelId' => $imageModel->id,
            ...$payload,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors([$field]);

    expect(ImageGeneration::query()->count())->toBe(0);
})->with([
    'без промпта' => [[], 'prompt'],
    'изображений больше, чем отдаёт модель' => [['prompt' => 'Кот в скафандре', 'imagesCount' => 2], 'imagesCount'],
    'количество не число' => [['prompt' => 'Кот в скафандре', 'imagesCount' => 'много'], 'imagesCount'],
]);

test('статус отдаёт состояние своей генерации и причину отказа', function (): void {
    $user = editorUser();

    $running = ImageGeneration::factory()->running()->create(['user_id' => $user->id]);
    $failed = ImageGeneration::factory()->failed(MediaGenerationFailureReason::ProviderError)->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->getJson(route('image-editor.image-generations.show', ['generation' => $running->id]))
        ->assertOk()
        ->assertJsonPath('status', MediaGenerationStatus::Running->value)
        ->assertJsonPath('statusLabel', 'Выполняется')
        ->assertJsonPath('failureMessage', null)
        ->assertJsonPath('images', []);

    $this->actingAs($user)
        ->getJson(route('image-editor.image-generations.show', ['generation' => $failed->id]))
        ->assertOk()
        ->assertJsonPath('status', MediaGenerationStatus::Failed->value)
        ->assertJsonPath('failureMessage', MediaGenerationFailureReason::ProviderError->label());
});

test('чужая и несуществующая генерация одинаково недоступны', function (): void {
    $user = editorUser();
    $foreign = ImageGeneration::factory()->succeeded()->create(['user_id' => editorUser()->id]);

    $this->actingAs($user)
        ->getJson(route('image-editor.image-generations.show', ['generation' => $foreign->id]))
        ->assertNotFound();

    $this->actingAs($user)
        ->getJson(route('image-editor.image-generations.show', ['generation' => 999_999]))
        ->assertNotFound();
});

test('редактор запускает изменение с конкретным загруженным исходником', function (): void {
    $user = editorUser();
    $model = ImageModel::factory()->imageEdit()->create();
    $response = $this->actingAs($user)->post(route('image-editor.image-generations.store'), [
        ...editorGenerationPayload($model),
        'sourceFile' => UploadedFile::fake()->image('selected.png', width: 320, height: 240),
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('isStarted', true);

    $generation = ImageGeneration::query()->findOrFail($response->json('generationId'));
    $source = $generation->getFirstMedia(ImageGeneration::SOURCE_COLLECTION);
    expect($source)->not->toBeNull()
        ->and($source?->getCustomProperty(ImageGeneration::PIXELS_PROPERTY))->toBe(76800);
});

test('редактор отвергает неподходящий исходник до удержания денег', function (string $kind): void {
    $user = editorUser();
    $model = ImageModel::factory()->imageEdit()->create();
    $file = match ($kind) {
        'text' => UploadedFile::fake()->create(name: 'source.txt', kilobytes: 1, mimeType: 'text/plain'),
        'large' => UploadedFile::fake()->image('source.png')->size(20481),
        'gif' => UploadedFile::fake()->image('source.gif'),
    };
    $this->actingAs($user)->post(route('image-editor.image-generations.store'), [
        ...editorGenerationPayload($model), 'sourceFile' => $file,
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('sourceFile');
    expect(ImageGeneration::query()->count())->toBe(0)
        ->and($user->refresh()->balance)->toBe(100_000);
})->with(['text', 'large', 'gif']);

test('оценка изменения учитывает площадь исходника', function (): void {
    $user = editorUser();
    $model = ImageModel::factory()->imageEdit()->create([
        'price_rule' => new ImagePriceRuleData(
            formula: ImagePriceFormula::PerArea,
            expectedUnit: 'megapixels', expectedUnitPrice: 400_000, countsInput: true,
        ),
        'provider_billing_unit' => 'megapixels',
    ]);
    $base = $this->actingAs($user)->postJson(route('image-editor.image-generations.estimate'), editorGenerationPayload($model))->assertOk()->json('estimatedPrice');
    $withSource = $this->postJson(route('image-editor.image-generations.estimate'), [
        ...editorGenerationPayload($model), 'inputPixels' => 2_000_000,
    ])->assertOk()->json('estimatedPrice');
    expect($withSource)->toBeGreaterThan($base);
});

<?php

declare(strict_types=1);

use App\Actions\Image\EstimateImageGenerationPrice;
use App\Actions\Image\StartImageGeneration;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageGenerationRequestData;
use App\Data\Image\ImageModelParameterData;
use App\Data\Image\ImageSizeData;
use App\Data\Image\ImageSizeLimitsData;
use App\Enums\ImageParameter;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\User;
use App\Support\ImagePriceRules;
use App\Support\ImageSizeCalculator;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');
    Config::set('billing.usd_rate_kopecks', 10000);

    // Запуск ставит задачу выполнения: здесь проверяется только вписанный
    // размер, а выполнение генерации покрыто отдельным тестом.
    Queue::fake();
});

/**
 * Модель каталога с настоящей формулой расчёта, ценой провайдера
 * и ограничениями размера.
 *
 * @param  array<int, string>  $sizes  допустимые значения размера
 */
function sizeLimitedModel(
    string $modelCode,
    int $unitPrice,
    ?ImageSizeLimitsData $limits,
    array $sizes,
    ?ImageParameter $extraParameter = null,
    string $extraValue = '',
): ImageModel {
    $parameters = [new ImageModelParameterData(name: ImageParameter::ImageSize, values: $sizes)];

    if ($extraParameter instanceof ImageParameter) {
        $parameters[] = new ImageModelParameterData(name: $extraParameter, values: [$extraValue]);
    }

    return ImageModel::factory()->create([
        'model_code' => $modelCode,
        'markup_percent' => 0,
        'price_rule' => app(ImagePriceRules::class)->forModel($modelCode),
        'provider_billing_unit' => 'units',
        'provider_unit_price' => $unitPrice,
        'size_limits' => $limits,
        'parameters' => $parameters,
    ]);
}

test('размер вписывается в ограничения модели', function (?ImageSizeLimitsData $limits, string $requested, int $width, int $height): void {
    $size = ImageSizeCalculator::resolve(
        parameters: [new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: $requested)],
        limits: $limits,
    );

    expect($size?->width)->toBe($width)
        ->and($size?->height)->toBe($height);
})->with([
    'мелкий результат растёт до наименьшей площади' => [
        new ImageSizeLimitsData(minArea: 1048576, maxArea: 4194304),
        '512x512',
        1024,
        1024,
    ],
    'сторона округляется вверх до кратной' => [
        new ImageSizeLimitsData(multipleOf: 16),
        '1000x1000',
        1008,
        1008,
    ],
    'крупный результат уменьшается до наибольшей площади' => [
        new ImageSizeLimitsData(maxArea: 1048576),
        '2048x2048',
        1024,
        1024,
    ],
    'сторона зажимается в своих границах' => [
        new ImageSizeLimitsData(maxWidth: 1280, minHeight: 512),
        '2000x256',
        1280,
        512,
    ],
    'модель без ограничений размер не меняет' => [null, '1000x1000', 1000, 1000],
]);

test('пресет провайдера тоже вписывается в ограничения модели', function (): void {
    $size = ImageSizeCalculator::resolve(
        parameters: [new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: 'square')],
        limits: new ImageSizeLimitsData(minArea: 1048576),
    );

    expect($size)->toEqual(new ImageSizeData(width: 1024, height: 1024));
});

test('объявленная цена считается по вписанному размеру', function (): void {
    $ideogram = sizeLimitedModel(
        modelCode: 'ideogram/v4',
        unitPrice: 100_000,
        limits: new ImageSizeLimitsData(multipleOf: 16),
        sizes: ['1000x1000'],
        extraParameter: ImageParameter::RenderingSpeed,
        extraValue: 'TURBO',
    );

    $parameters = [
        new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: '1000x1000'),
        new ImageGenerationParameterData(name: ImageParameter::RenderingSpeed, value: 'TURBO'),
    ];

    $estimate = app(EstimateImageGenerationPrice::class)->handle(
        imageModel: $ideogram,
        parameters: $parameters,
        imagesCount: 1,
    );

    // 1008 × 1008 / 2²⁰ × 0,75 единицы по 0,01 $ — 73 копейки, а не 72
    // за запрошенные 1000 × 1000.
    expect($estimate)->toBe(73);
});

test('запуск сохраняет в параметрах генерации вписанный размер, а не запрошенный', function (): void {
    $seedream = sizeLimitedModel(
        modelCode: 'bytedance/seedream/v5/pro/text-to-image',
        unitPrice: 675_000,
        limits: new ImageSizeLimitsData(minArea: 1048576, maxArea: 4194304),
        sizes: ['512x512'],
    );

    $user = User::factory()->create(['balance' => 100_000]);

    $result = app(StartImageGeneration::class)->handle(
        user: $user,
        request: new ImageGenerationRequestData(
            imageModelId: $seedream->id,
            prompt: 'Кот в скафандре',
            parameters: [new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: '512x512')],
            imagesCount: 1,
        ),
    );

    $generation = ImageGeneration::query()->findOrFail($result->generationId);
    $imageSize = null;

    foreach ($generation->parameters as $parameter) {
        if ($parameter->name === ImageParameter::ImageSize) {
            $imageSize = $parameter->value;
        }
    }

    expect($result->isStarted)->toBeTrue()
        ->and($imageSize)->toBe('1024x1024')
        ->and($generation->held_amount)->toBe(675);
});

test('модель без ограничений размера сохраняет запрошенный размер', function (): void {
    $imageModel = sizeLimitedModel(
        modelCode: 'bytedance/seedream/v5/lite/text-to-image',
        unitPrice: 350_000,
        limits: null,
        sizes: ['512x512'],
    );

    $user = User::factory()->create(['balance' => 100_000]);

    $result = app(StartImageGeneration::class)->handle(
        user: $user,
        request: new ImageGenerationRequestData(
            imageModelId: $imageModel->id,
            prompt: 'Кот в скафандре',
            parameters: [new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: '512x512')],
            imagesCount: 1,
        ),
    );

    $generation = ImageGeneration::query()->findOrFail($result->generationId);
    $imageSize = null;

    foreach ($generation->parameters as $parameter) {
        if ($parameter->name === ImageParameter::ImageSize) {
            $imageSize = $parameter->value;
        }
    }

    expect($imageSize)->toBe('512x512');
});

test('модель, задающая размер соотношением и разрешением, параметров не меняет', function (): void {
    $imageModel = ImageModel::factory()->megapixel()->create([
        'markup_percent' => 0,
        'size_limits' => new ImageSizeLimitsData(minArea: 1048576),
    ]);

    $user = User::factory()->create(['balance' => 100_000]);

    $result = app(StartImageGeneration::class)->handle(
        user: $user,
        request: new ImageGenerationRequestData(
            imageModelId: $imageModel->id,
            prompt: 'Кот в скафандре',
            parameters: [
                new ImageGenerationParameterData(name: ImageParameter::AspectRatio, value: '1:1'),
                new ImageGenerationParameterData(name: ImageParameter::Resolution, value: '1K'),
            ],
            imagesCount: 1,
        ),
    );

    $generation = ImageGeneration::query()->findOrFail($result->generationId);
    $values = [];

    foreach ($generation->parameters as $parameter) {
        $values[$parameter->name->value] = $parameter->value;
    }

    expect($values)->toBe(['aspect_ratio' => '1:1', 'resolution' => '1K']);
});

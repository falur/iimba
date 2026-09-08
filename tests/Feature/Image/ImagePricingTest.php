<?php

declare(strict_types=1);

use App\Actions\Image\EstimateImageGenerationPrice;
use App\Actions\Image\ListAvailableImageModels;
use App\Data\Billing\BillingUnitsData;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImagePriceMatrixEntryData;
use App\Data\Image\ImagePriceMultiplierData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImagePriceStepData;
use App\Data\Image\ImageSizeData;
use App\Enums\ImageGenerationMode;
use App\Enums\ImageParameter;
use App\Enums\ImagePriceFormula;
use App\Models\ImageModel;
use App\Support\ImagePricing;
use App\Support\ImageSizeCalculator;
use App\Support\MediaPricing;

/**
 * Значение параметра генерации.
 */
function parameterValue(ImageParameter $name, string $value): ImageGenerationParameterData
{
    return new ImageGenerationParameterData(name: $name, value: $value);
}

/**
 * Формула количества единиц с ожидаемой ценой провайдера.
 *
 * @param  array<int, ImagePriceStepData>  $steps
 * @param  array<int, ImagePriceMultiplierData>  $multipliers
 * @param  array<int, ImagePriceMatrixEntryData>  $matrix
 */
function priceRule(
    ImagePriceFormula $formula,
    int $expectedUnitPrice = 400_000,
    bool $roundsAreaUp = false,
    int $extraUnitNumerator = 1,
    int $extraUnitDenominator = 1,
    array $steps = [],
    array $multipliers = [],
    array $matrix = [],
    bool $countsInput = false,
    int $promptTokenUnitsPerMillion = 0,
): ImagePriceRuleData {
    return new ImagePriceRuleData(
        formula: $formula,
        expectedUnit: 'units',
        expectedUnitPrice: $expectedUnitPrice,
        roundsAreaUp: $roundsAreaUp,
        extraUnitNumerator: $extraUnitNumerator,
        extraUnitDenominator: $extraUnitDenominator,
        steps: $steps,
        multipliers: $multipliers,
        matrix: $matrix,
        countsInput: $countsInput,
        promptTokenUnitsPerMillion: $promptTokenUnitsPerMillion,
    );
}

/**
 * Себестоимость генерации: число единиц по формуле изображений, затем общий
 * денежный аппарат.
 *
 * @param  array<int, ImageSizeData>  $images
 * @param  array<int, ImageGenerationParameterData>  $parameters
 */
function imageCostThousandths(
    ImagePriceRuleData $rule,
    int $unitPrice,
    array $images,
    array $parameters,
    int $inputPixels = 0,
    string $prompt = '',
): ?int {
    $units = ImagePricing::units(
        rule: $rule,
        images: $images,
        parameters: $parameters,
        inputPixels: $inputPixels,
        prompt: $prompt,
    );

    return $units instanceof BillingUnitsData
        ? MediaPricing::costThousandths(units: $units, unitPrice: $unitPrice)
        : null;
}

test('единиц столько же, сколько изображений результата', function (): void {
    $rule = priceRule(ImagePriceFormula::PerImage);
    $size = new ImageSizeData(width: 1024, height: 1024);

    $cost = imageCostThousandths(rule: $rule, unitPrice: 400_000, images: [$size, $size, $size], parameters: []);

    expect($cost)->toBe(1_200_000)
        ->and(MediaPricing::providerCost($cost))->toBe(1200)
        ->and(MediaPricing::amount(costThousandths: $cost, markupPercent: 100))->toBe(2400);
});

test('площадь считается в мегапикселях провайдера и дробно', function (int $width, int $height, int $expectedCost): void {
    $rule = priceRule(ImagePriceFormula::PerArea, expectedUnitPrice: 100_000);

    $cost = imageCostThousandths(
        rule: $rule,
        unitPrice: 100_000,
        images: [new ImageSizeData(width: $width, height: $height)],
        parameters: [],
    );

    expect($cost)->toBe($expectedCost);
})->with([
    'четверть мегапикселя стоит четверть единицы' => [512, 512, 25_000],
    'ровно мегапиксель — одна единица' => [1024, 1024, 100_000],
    'два с четвертью мегапикселя считаются дробно' => [2048, 1152, 225_000],
    'миллион пикселей мегапикселя не набирает' => [1000, 1000, 95_368],
]);

test('площадь округляется вверх только там, где провайдер это объявил', function (): void {
    $images = [new ImageSizeData(width: 1280, height: 1024)];

    $fractional = imageCostThousandths(
        rule: priceRule(ImagePriceFormula::PerArea, expectedUnitPrice: 30_000),
        unitPrice: 30_000,
        images: $images,
        parameters: [],
    );

    $roundedUp = imageCostThousandths(
        rule: priceRule(ImagePriceFormula::PerArea, expectedUnitPrice: 30_000, roundsAreaUp: true),
        unitPrice: 30_000,
        images: $images,
        parameters: [],
    );

    expect($fractional)->toBe(37_500)
        ->and($roundedUp)->toBe(60_000);
});

test('ступени числа единиц выбираются по площади результата', function (): void {
    $rule = priceRule(
        ImagePriceFormula::PerAreaSteps,
        expectedUnitPrice: 675_000,
        steps: [
            new ImagePriceStepData(maxPixels: 2359296, units: 1000),
            new ImagePriceStepData(maxPixels: 4194304, units: 2000),
        ],
    );

    $small = imageCostThousandths(rule: $rule, unitPrice: 675_000, images: [new ImageSizeData(width: 1024, height: 1024)], parameters: []);
    $large = imageCostThousandths(rule: $rule, unitPrice: 675_000, images: [new ImageSizeData(width: 2048, height: 2048)], parameters: []);

    expect($small)->toBe(675_000)
        ->and($large)->toBe(1_350_000);
});

test('множитель по значению параметра меняет число единиц', function (string $resolution, int $expectedCost): void {
    $rule = priceRule(
        ImagePriceFormula::PerImage,
        multipliers: [
            new ImagePriceMultiplierData(
                parameter: ImageParameter::Resolution,
                values: ['0.5K' => 750, '1K' => 1000, '2K' => 1500, '4K' => 2000],
            ),
        ],
    );

    $cost = imageCostThousandths(
        rule: $rule,
        unitPrice: 400_000,
        images: [new ImageSizeData(width: 1024, height: 1024)],
        parameters: [parameterValue(ImageParameter::Resolution, $resolution)],
    );

    expect($cost)->toBe($expectedCost);
})->with([
    ['0.5K', 300_000],
    ['1K', 400_000],
    ['2K', 600_000],
    ['4K', 800_000],
]);

test('первая единица целая, каждая следующая — своей долей', function (): void {
    $rule = priceRule(ImagePriceFormula::FirstPlusExtra, expectedUnitPrice: 300_000, extraUnitDenominator: 2);

    $withinFirst = imageCostThousandths(rule: $rule, unitPrice: 300_000, images: [new ImageSizeData(width: 1024, height: 1024)], parameters: []);
    $overFirst = imageCostThousandths(rule: $rule, unitPrice: 300_000, images: [new ImageSizeData(width: 1280, height: 1024)], parameters: []);

    expect($withinFirst)->toBe(300_000)
        ->and($overFirst)->toBe(450_000);
});

test('площадь исходного изображения складывается с площадью результата до округления', function (): void {
    $rule = priceRule(
        ImagePriceFormula::FirstPlusExtra,
        expectedUnitPrice: 300_000,
        extraUnitDenominator: 2,
        countsInput: true,
    );

    $cost = imageCostThousandths(
        rule: $rule,
        unitPrice: 300_000,
        images: [new ImageSizeData(width: 1280, height: 1024)],
        parameters: [],
        inputPixels: 1024 * 768,
    );

    expect($cost)->toBe(450_000);
});

test('таблица задаёт число единиц по сочетанию параметров, а неизвестное сочетание объявить нельзя', function (): void {
    $rule = priceRule(
        ImagePriceFormula::Matrix,
        expectedUnitPrice: 10_000_000,
        matrix: [
            new ImagePriceMatrixEntryData(conditions: ['image_size' => '1024x1024', 'quality' => 'high'], units: 211),
            new ImagePriceMatrixEntryData(conditions: ['image_size' => '1024x1024', 'quality' => 'low'], units: 6),
        ],
    );

    $size = new ImageSizeData(width: 1024, height: 1024);

    $high = imageCostThousandths(rule: $rule, unitPrice: 10_000_000, images: [$size], parameters: [
        parameterValue(ImageParameter::ImageSize, '1024x1024'),
        parameterValue(ImageParameter::Quality, 'high'),
    ]);

    $low = imageCostThousandths(rule: $rule, unitPrice: 10_000_000, images: [$size, $size], parameters: [
        parameterValue(ImageParameter::ImageSize, '1024x1024'),
        parameterValue(ImageParameter::Quality, 'low'),
    ]);

    $unknown = imageCostThousandths(rule: $rule, unitPrice: 10_000_000, images: [$size], parameters: [
        parameterValue(ImageParameter::ImageSize, '640x480'),
        parameterValue(ImageParameter::Quality, 'high'),
    ]);

    expect($high)->toBe(2_110_000)
        ->and($low)->toBe(120_000)
        ->and($unknown)->toBeNull();
});

test('токены промпта считаются по длине текста', function (): void {
    expect(ImagePricing::promptTokens(''))->toBe(0)
        ->and(ImagePricing::promptTokens('кот'))->toBe(1)
        ->and(ImagePricing::promptTokens('кота'))->toBe(2)
        ->and(ImagePricing::promptTokens(str_repeat('к', 300)))->toBe(100);
});

test('доли копейки округляются вверх, а не в ноль', function (): void {
    $rule = priceRule(ImagePriceFormula::PerImage, expectedUnitPrice: 1);

    $cost = imageCostThousandths(rule: $rule, unitPrice: 1, images: [new ImageSizeData(width: 1, height: 1)], parameters: []);

    expect(MediaPricing::providerCost($cost))->toBe(1)
        ->and(MediaPricing::amount(costThousandths: $cost, markupPercent: 0))->toBe(1);
});

test('размер выводится из пресета провайдера, явной пары сторон или соотношения с разрешением', function (array $parameters, ?int $width, ?int $height): void {
    $size = ImageSizeCalculator::resolve($parameters);

    if ($width === null) {
        expect($size)->toBeNull();

        return;
    }

    expect($size?->width)->toBe($width)
        ->and($size?->height)->toBe($height);
})->with([
    'пресет квадрата' => [[parameterValue(ImageParameter::ImageSize, 'square_hd')], 1024, 1024],
    'явная пара сторон' => [[parameterValue(ImageParameter::ImageSize, '1280x720')], 1280, 720],
    'соотношение и разрешение' => [
        [parameterValue(ImageParameter::AspectRatio, '16:9'), parameterValue(ImageParameter::Resolution, '2K')],
        2048,
        1152,
    ],
    'половина килопикселя' => [
        [parameterValue(ImageParameter::AspectRatio, '1:1'), parameterValue(ImageParameter::Resolution, '0.5K')],
        512,
        512,
    ],
    'одного соотношения мало' => [[parameterValue(ImageParameter::AspectRatio, '16:9')], null, null],
]);

test('примерная цена мегапиксельной модели растёт с количеством изображений', function (): void {
    $imageModel = ImageModel::factory()->megapixel()->create(['markup_percent' => 100]);

    $parameters = [
        parameterValue(ImageParameter::AspectRatio, '1:1'),
        parameterValue(ImageParameter::Resolution, '1K'),
    ];

    $estimate = app(EstimateImageGenerationPrice::class);

    expect($estimate->handle(imageModel: $imageModel, parameters: $parameters, imagesCount: 1))->toBe(600)
        ->and($estimate->handle(imageModel: $imageModel, parameters: $parameters, imagesCount: 2))->toBe(1200);
});

test('цена модели без выводимого размера и без формулы неизвестна', function (): void {
    $withoutSize = ImageModel::factory()->megapixel()->create();
    $withoutRule = ImageModel::factory()->withoutPriceRule()->create();

    $estimate = app(EstimateImageGenerationPrice::class);

    expect($estimate->handle(
        imageModel: $withoutSize,
        parameters: [parameterValue(ImageParameter::OutputFormat, 'png')],
        imagesCount: 1,
    ))->toBeNull()
        ->and($estimate->handle(imageModel: $withoutRule, parameters: [], imagesCount: 1))->toBeNull();
});

test('цена модели, которой провайдер цену не отдал, неизвестна', function (): void {
    $imageModel = ImageModel::factory()->withoutProviderPrice()->create();

    expect(app(EstimateImageGenerationPrice::class)->handle(imageModel: $imageModel, parameters: [], imagesCount: 1))
        ->toBeNull();
});

test('в выбор попадают только доступные модели нужного режима с их параметрами и ценой', function (): void {
    ImageModel::factory()->create(['sort_order' => 1, 'markup_percent' => 100]);
    ImageModel::factory()->inactive()->create(['sort_order' => 2]);
    ImageModel::factory()->unlisted()->create(['sort_order' => 3]);
    ImageModel::factory()->unsupported()->create(['sort_order' => 4]);
    ImageModel::factory()->withoutPriceRule()->create(['sort_order' => 5]);
    ImageModel::factory()->withoutProviderPrice()->create(['sort_order' => 6]);
    ImageModel::factory()->imageEdit()->create(['sort_order' => 7]);

    $options = app(ListAvailableImageModels::class)->handle(ImageGenerationMode::TextToImage);

    expect($options)->toHaveCount(1)
        ->and($options[0]->mode)->toBe(ImageGenerationMode::TextToImage)
        ->and($options[0]->estimatedPrice)->toBe(800)
        ->and($options[0]->maxImages)->toBe(4)
        ->and($options[0]->parameters)->toHaveCount(2);
});

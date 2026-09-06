<?php

declare(strict_types=1);

use App\Actions\Image\EstimateImageGenerationPrice;
use App\Actions\Image\ListAvailableImageModels;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImagePriceMatrixEntryData;
use App\Data\Image\ImagePriceMultiplierData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImagePriceTierData;
use App\Data\Image\ImageSizeData;
use App\Enums\ImageBillingUnit;
use App\Enums\ImageGenerationMode;
use App\Enums\ImageParameter;
use App\Models\ImageModel;
use App\Support\ImagePricing;
use App\Support\ImageSizeCalculator;

/**
 * Значение параметра генерации.
 */
function parameterValue(ImageParameter $name, string $value): ImageGenerationParameterData
{
    return new ImageGenerationParameterData(name: $name, value: $value);
}

test('цена за изображение считается по числу изображений', function (): void {
    $rule = new ImagePriceRuleData(unit: ImageBillingUnit::Image, price: 400_000);
    $size = new ImageSizeData(width: 1024, height: 1024);

    $cost = ImagePricing::costThousandths(rule: $rule, images: [$size, $size, $size], parameters: []);

    expect($cost)->toBe(1_200_000)
        ->and(ImagePricing::providerCost($cost))->toBe(1200)
        ->and(ImagePricing::amount(costThousandths: $cost, markupPercent: 100))->toBe(2400);
});

test('мегапиксели считаются так же, как их считает провайдер', function (int $width, int $height, int $expectedCost): void {
    $rule = new ImagePriceRuleData(unit: ImageBillingUnit::Megapixel, price: 15_000, firstPrice: 30_000);

    $cost = ImagePricing::costThousandths(
        rule: $rule,
        images: [new ImageSizeData(width: $width, height: $height)],
        parameters: [],
    );

    expect($cost)->toBe($expectedCost);
})->with([
    'четверть мегапикселя считается целым' => [512, 512, 30_000],
    'мегапиксель с небольшим избытком остаётся одним' => [1024, 1024, 30_000],
    'два мегапикселя — первый плюс дополнительный' => [1920, 1080, 45_000],
    'четыре мегапикселя — первый плюс три' => [2048, 2048, 75_000],
]);

test('ступени цены выбираются по площади результата', function (): void {
    $rule = new ImagePriceRuleData(
        unit: ImageBillingUnit::Image,
        price: 1_350_000,
        tiers: [
            new ImagePriceTierData(maxPixels: 2359296, price: 675_000),
            new ImagePriceTierData(maxPixels: 4194304, price: 1_350_000),
        ],
    );

    $small = ImagePricing::costThousandths(rule: $rule, images: [new ImageSizeData(width: 1024, height: 1024)], parameters: []);
    $large = ImagePricing::costThousandths(rule: $rule, images: [new ImageSizeData(width: 2048, height: 2048)], parameters: []);

    expect($small)->toBe(675_000)
        ->and($large)->toBe(1_350_000);
});

test('множитель по значению параметра меняет цену', function (string $resolution, int $expectedCost): void {
    $rule = new ImagePriceRuleData(
        unit: ImageBillingUnit::Image,
        price: 400_000,
        multipliers: [
            new ImagePriceMultiplierData(
                parameter: ImageParameter::Resolution,
                values: ['0.5K' => 750, '1K' => 1000, '2K' => 1500, '4K' => 2000],
            ),
        ],
    );

    $cost = ImagePricing::costThousandths(
        rule: $rule,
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

test('мегапиксели исходного изображения тарифицируются, когда правило их считает', function (): void {
    $rule = new ImagePriceRuleData(unit: ImageBillingUnit::Megapixel, price: 15_000, firstPrice: 30_000, countsInput: true);

    $withoutInput = ImagePricing::costThousandths(
        rule: $rule,
        images: [new ImageSizeData(width: 1024, height: 1024)],
        parameters: [],
    );

    $withInput = ImagePricing::costThousandths(
        rule: $rule,
        images: [new ImageSizeData(width: 1024, height: 1024)],
        parameters: [],
        inputPixels: 1024 * 1024,
    );

    expect($withoutInput)->toBe(30_000)
        ->and($withInput)->toBe(45_000);
});

test('ценовая таблица задаёт цену изображения по сочетанию параметров', function (): void {
    $rule = new ImagePriceRuleData(
        unit: ImageBillingUnit::Image,
        price: 4_010_000,
        matrix: [
            new ImagePriceMatrixEntryData(
                conditions: ['image_size' => '1024x1024', 'quality' => 'high'],
                price: 2_110_000,
            ),
            new ImagePriceMatrixEntryData(
                conditions: ['image_size' => '1024x1024', 'quality' => 'low'],
                price: 60_000,
            ),
        ],
    );

    $size = new ImageSizeData(width: 1024, height: 1024);

    $high = ImagePricing::costThousandths(rule: $rule, images: [$size], parameters: [
        parameterValue(ImageParameter::ImageSize, '1024x1024'),
        parameterValue(ImageParameter::Quality, 'high'),
    ]);

    $low = ImagePricing::costThousandths(rule: $rule, images: [$size, $size], parameters: [
        parameterValue(ImageParameter::ImageSize, '1024x1024'),
        parameterValue(ImageParameter::Quality, 'low'),
    ]);

    $unknown = ImagePricing::costThousandths(rule: $rule, images: [$size], parameters: [
        parameterValue(ImageParameter::ImageSize, '640x480'),
        parameterValue(ImageParameter::Quality, 'high'),
    ]);

    expect($high)->toBe(2_110_000)
        ->and($low)->toBe(120_000)
        ->and($unknown)->toBe(4_010_000);
});

test('входное изображение добавляет к цене отдельную плату', function (): void {
    $rule = new ImagePriceRuleData(
        unit: ImageBillingUnit::Image,
        price: 2_110_000,
        inputPrice: 120_000,
    );

    $size = new ImageSizeData(width: 1024, height: 1024);

    expect(ImagePricing::costThousandths(rule: $rule, images: [$size], parameters: []))->toBe(2_110_000)
        ->and(ImagePricing::costThousandths(rule: $rule, images: [$size], parameters: [], inputPixels: 1024 * 1024))
        ->toBe(2_230_000);
});

test('доли копейки округляются вверх, а не в ноль', function (): void {
    $rule = new ImagePriceRuleData(unit: ImageBillingUnit::Image, price: 1);

    $cost = ImagePricing::costThousandths(rule: $rule, images: [new ImageSizeData(width: 1, height: 1)], parameters: []);

    expect(ImagePricing::providerCost($cost))->toBe(1)
        ->and(ImagePricing::amount(costThousandths: $cost, markupPercent: 0))->toBe(1);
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

test('цена модели без выводимого размера и без правила неизвестна', function (): void {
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

test('в выбор попадают только доступные модели нужного режима с их параметрами и ценой', function (): void {
    ImageModel::factory()->create(['sort_order' => 1, 'markup_percent' => 100]);
    ImageModel::factory()->inactive()->create(['sort_order' => 2]);
    ImageModel::factory()->unlisted()->create(['sort_order' => 3]);
    ImageModel::factory()->unsupported()->create(['sort_order' => 4]);
    ImageModel::factory()->withoutPriceRule()->create(['sort_order' => 5]);
    ImageModel::factory()->imageEdit()->create(['sort_order' => 6]);

    $options = app(ListAvailableImageModels::class)->handle(ImageGenerationMode::TextToImage);

    expect($options)->toHaveCount(1)
        ->and($options[0]->mode)->toBe(ImageGenerationMode::TextToImage)
        ->and($options[0]->estimatedPrice)->toBe(800)
        ->and($options[0]->maxImages)->toBe(4)
        ->and($options[0]->parameters)->toHaveCount(2);
});

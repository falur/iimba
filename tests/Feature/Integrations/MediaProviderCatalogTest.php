<?php

declare(strict_types=1);

use App\Enums\ImageGenerationMode;
use App\Enums\ImageParameter;
use App\Enums\MediaSourceImageField;
use App\Integrations\Contracts\MediaProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Config::set('fal.key', 'test-key');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');

    Http::preventStrayRequests();
});

/**
 * Описание модели у провайдера: метаданные и схема входа.
 *
 * @param  array<string, mixed>  $properties  свойства схемы входа
 * @return array<string, mixed>
 */
function falModel(string $endpointId, string $category, array $properties, string $status = 'active'): array
{
    return [
        'endpoint_id' => $endpointId,
        'metadata' => [
            'display_name' => 'Название '.$endpointId,
            'description' => 'Описание '.$endpointId,
            'category' => $category,
            'status' => $status,
        ],
        'openapi' => [
            'components' => [
                'schemas' => [
                    'GenerationInput' => ['properties' => $properties],
                    'GenerationOutput' => ['properties' => ['images' => ['type' => 'array']]],
                ],
            ],
        ],
    ];
}

/**
 * Свойства схемы входа модели создания изображений.
 *
 * @return array<string, mixed>
 */
function falImageProperties(int $maxImages = 8): array
{
    return [
        'prompt' => ['type' => 'string'],
        'image_size' => [
            'anyOf' => [
                ['enum' => ['square_hd', 'portrait_4_3', 'landscape_16_9']],
                ['$ref' => '#/components/schemas/ImageSize'],
            ],
        ],
        'num_images' => ['type' => 'integer', 'maximum' => $maxImages],
        'output_format' => ['enum' => ['jpeg', 'png']],
        'seed' => ['type' => 'integer'],
    ];
}

/**
 * Цены эндпоинтов у провайдера.
 *
 * @param  array<int, array<string, mixed>>  $models
 * @return array<int, array<string, mixed>>
 */
function falPrices(array $models, string $unit = 'images', string $unitPrice = '0.04'): array
{
    return array_map(
        static fn (array $model): array => [
            'endpoint_id' => $model['endpoint_id'],
            'unit' => $unit,
            'unit_price' => $unitPrice,
        ],
        $models,
    );
}

/**
 * Ответ платформы одной страницей: модели и их цены. Адрес каталога сужен
 * до запроса с параметрами — подделка вызывает все подходящие заготовки,
 * и адрес цен иначе вычерпывал бы последовательность страниц каталога.
 *
 * @param  array<int, array<string, mixed>>  $models
 * @param  array<int, array<string, mixed>>|null  $prices
 */
function fakeImageCatalog(array $models, ?array $prices = null): void
{
    Http::fake([
        'fal.test/v1/models/pricing*' => Http::response([
            'prices' => $prices ?? falPrices($models),
            'has_more' => false,
            'next_cursor' => null,
        ]),
        'fal.test/v1/models?*' => Http::response(['models' => $models, 'has_more' => false, 'next_cursor' => null]),
    ]);
}

test('описание модели собирается из метаданных и схемы входа', function (): void {
    fakeImageCatalog([falModel(endpointId: 'fal-ai/nano-banana-2', category: 'text-to-image', properties: falImageProperties())]);

    $catalog = app(MediaProvider::class)->imageModelDescriptions(['fal-ai/nano-banana-2']);

    expect($catalog->isAvailable)->toBeTrue()
        ->and($catalog->descriptions)->toHaveCount(1)
        ->and($catalog->missingModelCodes)->toBeEmpty()
        ->and($catalog->unsupportedModelCodes)->toBeEmpty();

    $description = $catalog->descriptions[0];

    expect($description->modelCode)->toBe('fal-ai/nano-banana-2')
        ->and($description->name)->toBe('Название fal-ai/nano-banana-2')
        ->and($description->mode)->toBe(ImageGenerationMode::TextToImage)
        ->and($description->maxImages)->toBe(4)
        ->and($description->isDeprecated)->toBeFalse()
        ->and($description->billingUnit)->toBe('images')
        ->and($description->unitPrice)->toBe(400_000)
        ->and($description->sourceImageField)->toBeNull()
        ->and($description->parameters)->toHaveCount(2)
        ->and($description->parameters[0]->name)->toBe(ImageParameter::ImageSize)
        ->and($description->parameters[0]->values)->toBe(['square_hd', 'portrait_4_3', 'landscape_16_9'])
        ->and($description->parameters[1]->name)->toBe(ImageParameter::OutputFormat);
});

test('ограничения размера приходят из расширения схемы, а их отсутствие модель не отбраковывает', function (): void {
    $limited = falImageProperties();
    $limited['image_size']['x-fal'] = [
        'min_area' => 1048576,
        'max_area' => 4194304,
        'min_width' => 512,
        'max_width' => 4096,
        'min_height' => 512,
        'max_height' => 4096,
        'multiple_of' => 16,
    ];

    fakeImageCatalog([
        falModel(endpointId: 'bytedance/seedream/v5/pro/text-to-image', category: 'text-to-image', properties: $limited),
        falModel(endpointId: 'fal-ai/nano-banana-2', category: 'text-to-image', properties: falImageProperties()),
    ]);

    $catalog = app(MediaProvider::class)->imageModelDescriptions([
        'bytedance/seedream/v5/pro/text-to-image',
        'fal-ai/nano-banana-2',
    ]);

    expect($catalog->descriptions)->toHaveCount(2)
        ->and($catalog->descriptions[0]->sizeLimits?->minArea)->toBe(1048576)
        ->and($catalog->descriptions[0]->sizeLimits?->maxArea)->toBe(4194304)
        ->and($catalog->descriptions[0]->sizeLimits?->minWidth)->toBe(512)
        ->and($catalog->descriptions[0]->sizeLimits?->maxWidth)->toBe(4096)
        ->and($catalog->descriptions[0]->sizeLimits?->multipleOf)->toBe(16)
        ->and($catalog->descriptions[1]->sizeLimits)->toBeNull()
        ->and($catalog->unsupportedModelCodes)->toBeEmpty();
});

test('модель изменения приходит с полем, которым принимает исходное изображение', function (array $properties, MediaSourceImageField $field): void {
    fakeImageCatalog([falModel(endpointId: 'fal-ai/model/edit', category: 'image-to-image', properties: $properties)]);

    $catalog = app(MediaProvider::class)->imageModelDescriptions(['fal-ai/model/edit']);

    expect($catalog->descriptions[0]->mode)->toBe(ImageGenerationMode::ImageEdit)
        ->and($catalog->descriptions[0]->sourceImageField)->toBe($field);
})->with([
    'списком адресов' => [['image_urls' => ['type' => 'array'], 'image_size' => ['enum' => ['square_hd']]], MediaSourceImageField::Multiple],
    'одним адресом' => [['image_url' => ['type' => 'string'], 'image_size' => ['enum' => ['square_hd']]], MediaSourceImageField::Single],
]);

test('модель изменения без поля исходного изображения не поддерживается', function (): void {
    fakeImageCatalog([falModel(endpointId: 'fal-ai/model/edit', category: 'image-to-image', properties: falImageProperties())]);

    $catalog = app(MediaProvider::class)->imageModelDescriptions(['fal-ai/model/edit']);

    expect($catalog->descriptions)->toBeEmpty()
        ->and($catalog->unsupportedModelCodes)->toBe(['fal-ai/model/edit']);
});

test('модель с неизвестным режимом не поддерживается', function (): void {
    fakeImageCatalog([falModel(endpointId: 'fal-ai/video-model', category: 'text-to-video', properties: falImageProperties())]);

    $catalog = app(MediaProvider::class)->imageModelDescriptions(['fal-ai/video-model']);

    expect($catalog->isAvailable)->toBeTrue()
        ->and($catalog->descriptions)->toBeEmpty()
        ->and($catalog->missingModelCodes)->toBeEmpty()
        ->and($catalog->unsupportedModelCodes)->toBe(['fal-ai/video-model']);
});

test('код перечня, которого нет у провайдера, возвращается отдельным списком', function (): void {
    fakeImageCatalog([falModel(endpointId: 'fal-ai/nano-banana-2', category: 'text-to-image', properties: falImageProperties())]);

    $catalog = app(MediaProvider::class)->imageModelDescriptions(['fal-ai/nano-banana-2', 'fal-ai/flux-2-pro']);

    expect($catalog->descriptions)->toHaveCount(1)
        ->and($catalog->missingModelCodes)->toBe(['fal-ai/flux-2-pro'])
        ->and($catalog->unsupportedModelCodes)->toBeEmpty();
});

test('постраничный ответ дочитывается до конца', function (): void {
    $models = [
        falModel(endpointId: 'fal-ai/nano-banana-2', category: 'text-to-image', properties: falImageProperties()),
        falModel(endpointId: 'fal-ai/flux-2-pro', category: 'text-to-image', properties: falImageProperties()),
    ];

    Http::fake([
        'fal.test/v1/models/pricing*' => Http::response([
            'prices' => falPrices($models),
            'has_more' => false,
            'next_cursor' => null,
        ]),
        'fal.test/v1/models?*' => Http::sequence()
            ->push([
                'models' => [falModel(endpointId: 'fal-ai/nano-banana-2', category: 'text-to-image', properties: falImageProperties())],
                'has_more' => true,
                'next_cursor' => 'page-2',
            ])
            ->push([
                'models' => [falModel(endpointId: 'fal-ai/flux-2-pro', category: 'text-to-image', properties: falImageProperties())],
                'has_more' => false,
                'next_cursor' => null,
            ]),
    ]);

    $catalog = app(MediaProvider::class)->imageModelDescriptions(['fal-ai/nano-banana-2', 'fal-ai/flux-2-pro']);

    expect($catalog->descriptions)->toHaveCount(2)
        ->and($catalog->missingModelCodes)->toBeEmpty();

    Http::assertSent(fn (Request $request): bool => str_contains(haystack: $request->url(), needle: 'cursor=page-2'));
});

test('устаревшая у провайдера модель приходит с признаком устаревшей', function (): void {
    fakeImageCatalog([falModel(endpointId: 'ideogram/v4', category: 'text-to-image', properties: falImageProperties(), status: 'deprecated')]);

    $catalog = app(MediaProvider::class)->imageModelDescriptions(['ideogram/v4']);

    expect($catalog->descriptions[0]->isDeprecated)->toBeTrue();
});

test('недоступность провайдера оставляет каталог без данных, а не бросает исключение', function (): void {
    Http::fake(['fal.test/*' => Http::failedConnection()]);

    $catalog = app(MediaProvider::class)->imageModelDescriptions(['fal-ai/nano-banana-2']);

    expect($catalog->isAvailable)->toBeFalse()
        ->and($catalog->descriptions)->toBeEmpty()
        ->and($catalog->missingModelCodes)->toBeEmpty()
        ->and($catalog->unsupportedModelCodes)->toBeEmpty();
});

test('ошибка провайдера оставляет каталог без данных', function (): void {
    Http::fake(['fal.test/*' => Http::response(['error' => 'unauthorized'], 401)]);

    expect(app(MediaProvider::class)->imageModelDescriptions(['fal-ai/nano-banana-2'])->isAvailable)->toBeFalse();
});

test('без заданного прокси запрос к провайдеру не уходит', function (): void {
    Config::set('fal.proxy', '');
    Http::fake();

    expect(app(MediaProvider::class)->imageModelDescriptions(['fal-ai/nano-banana-2'])->isAvailable)->toBeFalse();

    Http::assertNothingSent();
});

test('запрос каталога уходит кодами перечня, со схемой входа и ключом провайдера', function (): void {
    fakeImageCatalog([]);

    app(MediaProvider::class)->imageModelDescriptions(['fal-ai/nano-banana-2', 'fal-ai/flux-2-pro']);

    Http::assertSent(function (Request $request): bool {
        return str_starts_with(haystack: $request->url(), needle: 'https://fal.test/v1/models?')
            && str_contains(haystack: $request->url(), needle: 'endpoint_id=fal-ai%2Fnano-banana-2')
            && str_contains(haystack: $request->url(), needle: 'endpoint_id=fal-ai%2Fflux-2-pro')
            && str_contains(haystack: $request->url(), needle: 'expand=openapi-3.0')
            && $request->hasHeader('Authorization', 'Key test-key');
    });

    Http::assertSent(function (Request $request): bool {
        return str_starts_with(haystack: $request->url(), needle: 'https://fal.test/v1/models/pricing?')
            && str_contains(haystack: $request->url(), needle: 'endpoint_id=fal-ai%2Fnano-banana-2')
            && str_contains(haystack: $request->url(), needle: 'endpoint_id=fal-ai%2Fflux-2-pro')
            && $request->hasHeader('Authorization', 'Key test-key');
    });

    Http::assertSentCount(2);
});

test('модель, цену которой провайдер не отдал, не поддерживается', function (): void {
    fakeImageCatalog(
        models: [falModel(endpointId: 'fal-ai/nano-banana-2', category: 'text-to-image', properties: falImageProperties())],
        prices: [],
    );

    $catalog = app(MediaProvider::class)->imageModelDescriptions(['fal-ai/nano-banana-2']);

    expect($catalog->isAvailable)->toBeTrue()
        ->and($catalog->descriptions)->toBeEmpty()
        ->and($catalog->unsupportedModelCodes)->toBe(['fal-ai/nano-banana-2']);
});

test('название единицы провайдера переносится как есть', function (): void {
    $models = [falModel(endpointId: 'fal-ai/flux-2-pro', category: 'text-to-image', properties: falImageProperties())];

    fakeImageCatalog(models: $models, prices: falPrices(models: $models, unit: 'processed megapixels', unitPrice: '0.03'));

    $catalog = app(MediaProvider::class)->imageModelDescriptions(['fal-ai/flux-2-pro']);

    expect($catalog->descriptions[0]->billingUnit)->toBe('processed megapixels')
        ->and($catalog->descriptions[0]->unitPrice)->toBe(300_000);
});

test('недоступность цен равна недоступности каталога', function (): void {
    Http::fake([
        'fal.test/v1/models/pricing*' => Http::response(status: 500),
        'fal.test/v1/models?*' => Http::response([
            'models' => [falModel(endpointId: 'fal-ai/nano-banana-2', category: 'text-to-image', properties: falImageProperties())],
            'has_more' => false,
            'next_cursor' => null,
        ]),
    ]);

    $catalog = app(MediaProvider::class)->imageModelDescriptions(['fal-ai/nano-banana-2']);

    expect($catalog->isAvailable)->toBeFalse()
        ->and($catalog->descriptions)->toBeEmpty();
});

test('перечень длиннее предела провайдера запрашивается частями', function (): void {
    Config::set('fal.catalog_batch_size', 2);

    fakeImageCatalog([]);

    $modelCodes = ['fal-ai/one', 'fal-ai/two', 'fal-ai/three'];

    $catalog = app(MediaProvider::class)->imageModelDescriptions($modelCodes);

    expect($catalog->missingModelCodes)->toBe($modelCodes);

    Http::assertSentCount(4);
});

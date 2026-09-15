<?php

declare(strict_types=1);

use App\Actions\Image\SyncImageModels;
use App\Enums\ImageGenerationMode;
use App\Enums\ImageParameter;
use App\Enums\ImagePriceFormula;
use App\Enums\MediaSourceFileField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Models\ImageModel;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    Config::set('fal.key', 'test-key');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('billing.usd_rate_kopecks', 10000);
    Config::set('fal.image_models', ['fal-ai/nano-banana-2']);
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => ['formula' => 'per_image', 'expected_unit' => 'images', 'expected_price' => '0.04'],
    ]);

    Http::preventStrayRequests();
});

/**
 * Модель у провайдера вместе со схемой входа.
 *
 * @param  array<string, mixed>|null  $properties
 * @return array<string, mixed>
 */
function catalogModel(string $endpointId, string $category = 'text-to-image', string $status = 'active', ?array $properties = null): array
{
    return [
        'endpoint_id' => $endpointId,
        'metadata' => [
            'display_name' => 'Название '.$endpointId,
            'description' => 'Описание провайдера',
            'category' => $category,
            'status' => $status,
        ],
        'openapi' => [
            'components' => [
                'schemas' => [
                    'Input' => [
                        'properties' => $properties ?? [
                            'image_size' => ['enum' => ['square_hd', 'landscape_16_9']],
                            'num_images' => ['type' => 'integer', 'maximum' => 4],
                        ],
                    ],
                ],
            ],
        ],
    ];
}

/**
 * Цены эндпоинтов у провайдера. Путь цен разбирается раньше пути каталога:
 * адрес каталога — его начало.
 *
 * @param  array<int, array<string, mixed>>  $models
 * @return array<int, array<string, mixed>>
 */
function catalogPrices(array $models, string $unit = 'images', string $unitPrice = '0.04'): array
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
 * Ответ платформы с моделями и их ценами. Провайдер отдаёт их постранично.
 * Адрес каталога сужен до запроса с параметрами: подделка вызывает все
 * подходящие заготовки, и адрес цен иначе вычерпывал бы последовательность
 * страниц каталога.
 *
 * @param  array<int, array<string, mixed>>  $models
 * @param  array<int, array<string, mixed>>|null  $prices
 */
function fakeImageProviderCatalog(array $models, bool $paginated = false, ?array $prices = null): void
{
    $pricing = ['prices' => $prices ?? catalogPrices($models), 'has_more' => false, 'next_cursor' => null];

    if (! $paginated) {
        Http::fake([
            'fal.test/v1/models/pricing*' => Http::response($pricing),
            'fal.test/v1/models?*' => Http::response(['models' => $models, 'has_more' => false, 'next_cursor' => null]),
        ]);

        return;
    }

    Http::fake([
        'fal.test/v1/models/pricing*' => Http::response($pricing),
        'fal.test/v1/models?*' => Http::sequence()
            ->push(['models' => array_slice(array: $models, offset: 0, length: 1), 'has_more' => true, 'next_cursor' => 'page-2'])
            ->push(['models' => array_slice(array: $models, offset: 1), 'has_more' => false, 'next_cursor' => null]),
    ]);
}

test('новая модель перечня создаётся выключенной с формулой расчёта и параметрами', function (): void {
    fakeImageProviderCatalog([catalogModel('fal-ai/nano-banana-2')]);

    $result = app(SyncImageModels::class)->handle();

    $imageModel = ImageModel::query()->where('model_code', 'fal-ai/nano-banana-2')->firstOrFail();

    expect($result->isProviderAvailable)->toBeTrue()
        ->and($result->created)->toBe(1)
        ->and($result->updated)->toBe(0)
        ->and($imageModel->provider)->toBe(ModelProvider::Fal)
        ->and($imageModel->mode)->toBe(ImageGenerationMode::TextToImage)
        ->and($imageModel->provider_name)->toBe('Название fal-ai/nano-banana-2')
        ->and($imageModel->provider_status)->toBe(ModelProviderStatus::Available)
        ->and($imageModel->billingUnit())->toBe('images')
        ->and($imageModel->unitPrice())->toBe(400_000)
        ->and($imageModel->price_rule?->expectedUnitPrice)->toBe(400_000)
        ->and($imageModel->max_images)->toBe(4)
        ->and($imageModel->is_listed)->toBeTrue()
        ->and($imageModel->is_active)->toBeFalse()
        ->and($imageModel->synced_at)->not->toBeNull()
        ->and($imageModel->parameter(ImageParameter::ImageSize)?->values)->toBe(['square_hd', 'landscape_16_9']);
});

test('модель изменения сохраняет поле, которым принимает исходное изображение', function (): void {
    Config::set('fal.image_models', ['fal-ai/nano-banana-2/edit']);
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2/edit' => ['formula' => 'per_image', 'expected_unit' => 'images', 'expected_price' => '0.04'],
    ]);

    fakeImageProviderCatalog([catalogModel(
        endpointId: 'fal-ai/nano-banana-2/edit',
        category: 'image-to-image',
        properties: ['image_urls' => ['type' => 'array'], 'image_size' => ['enum' => ['square_hd']]],
    )]);

    app(SyncImageModels::class)->handle();

    $imageModel = ImageModel::query()->where('model_code', 'fal-ai/nano-banana-2/edit')->firstOrFail();

    expect($imageModel->mode)->toBe(ImageGenerationMode::ImageEdit)
        ->and($imageModel->source_image_field)->toBe(MediaSourceFileField::ImageUrls)
        ->and($imageModel->isAvailableForNewRequests())->toBeFalse();
});

test('перечень длиннее страницы провайдера дочитывается до конца', function (): void {
    Config::set('fal.image_models', ['fal-ai/nano-banana-2', 'fal-ai/flux-1/schnell']);
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => ['formula' => 'per_image', 'expected_unit' => 'images', 'expected_price' => '0.04'],
        'fal-ai/flux-1/schnell' => ['formula' => 'per_area', 'expected_unit' => 'megapixels', 'expected_price' => '0.003'],
    ]);

    fakeImageProviderCatalog(
        models: [catalogModel('fal-ai/nano-banana-2'), catalogModel('fal-ai/flux-1/schnell')],
        paginated: true,
    );

    $result = app(SyncImageModels::class)->handle();

    expect($result->created)->toBe(2)
        ->and($result->missing)->toBe(0)
        ->and(ImageModel::query()->count())->toBe(2);
});

test('синхронизация не затрагивает поля администратора', function (): void {
    $imageModel = ImageModel::factory()->create([
        'model_code' => 'fal-ai/nano-banana-2',
        'is_active' => true,
        'markup_percent' => 40,
        'name' => 'Наше название',
        'description' => 'Наше описание',
        'sort_order' => 7,
    ]);

    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => ['formula' => 'per_image', 'expected_unit' => 'images', 'expected_price' => '0.08'],
    ]);

    $models = [catalogModel('fal-ai/nano-banana-2')];

    fakeImageProviderCatalog(models: $models, prices: catalogPrices(models: $models, unitPrice: '0.08'));

    $result = app(SyncImageModels::class)->handle();

    $imageModel->refresh();

    expect($result->created)->toBe(0)
        ->and($result->updated)->toBe(1)
        ->and($imageModel->is_active)->toBeTrue()
        ->and($imageModel->markup_percent)->toBe(40)
        ->and($imageModel->name)->toBe('Наше название')
        ->and($imageModel->description)->toBe('Наше описание')
        ->and($imageModel->sort_order)->toBe(7)
        ->and($imageModel->price_rule?->expectedUnitPrice)->toBe(800_000)
        ->and($imageModel->unitPrice())->toBe(800_000);
});

test('цена и единица провайдера попадают в каталог рядом с формулой', function (): void {
    $models = [catalogModel('fal-ai/nano-banana-2')];

    fakeImageProviderCatalog(models: $models, prices: catalogPrices(models: $models, unit: 'images', unitPrice: '0.04'));

    app(SyncImageModels::class)->handle();

    $imageModel = ImageModel::query()->where('model_code', 'fal-ai/nano-banana-2')->firstOrFail();

    expect($imageModel->provider_billing_unit)->toBe('images')
        ->and($imageModel->provider_unit_price)->toBe(400_000)
        ->and($imageModel->price_rule?->formula)->toBe(ImagePriceFormula::PerImage);
});

test('расхождение цены провайдера с объявленной пишет предупреждение, но модель не гасит', function (): void {
    Log::spy();

    $imageModel = ImageModel::factory()->create([
        'model_code' => 'fal-ai/nano-banana-2',
        'is_active' => true,
    ]);

    $models = [catalogModel('fal-ai/nano-banana-2')];

    fakeImageProviderCatalog(models: $models, prices: catalogPrices(models: $models, unit: 'megapixels', unitPrice: '0.09'));

    app(SyncImageModels::class)->handle();

    $imageModel->refresh();

    expect($imageModel->unitPrice())->toBe(900_000)
        ->and($imageModel->billingUnit())->toBe('megapixels')
        ->and($imageModel->provider_status)->toBe(ModelProviderStatus::Available)
        ->and($imageModel->isAvailableForNewRequests())->toBeTrue();

    Log::shouldHaveReceived('warning')->once();
});

test('совпавшие единица и цена предупреждения не пишут', function (): void {
    Log::spy();

    $models = [catalogModel('fal-ai/nano-banana-2')];

    fakeImageProviderCatalog(models: $models, prices: catalogPrices(models: $models, unit: 'images', unitPrice: '0.04'));

    app(SyncImageModels::class)->handle();

    Log::shouldNotHaveReceived('warning');
});

test('неизвестное название единицы синхронизацию не роняет', function (): void {
    $models = [catalogModel('fal-ai/nano-banana-2')];

    fakeImageProviderCatalog(models: $models, prices: catalogPrices(models: $models, unit: 'processed megapixels', unitPrice: '0.04'));

    $result = app(SyncImageModels::class)->handle();

    $imageModel = ImageModel::query()->where('model_code', 'fal-ai/nano-banana-2')->firstOrFail();

    expect($result->isProviderAvailable)->toBeTrue()
        ->and($result->created)->toBe(1)
        ->and($imageModel->billingUnit())->toBe('processed megapixels');
});

test('модель, цену которой провайдер не отдал, помечается неподдерживаемой', function (): void {
    $imageModel = ImageModel::factory()->create([
        'model_code' => 'fal-ai/nano-banana-2',
        'is_active' => true,
    ]);

    fakeImageProviderCatalog(models: [catalogModel('fal-ai/nano-banana-2')], prices: []);

    $result = app(SyncImageModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and($result->unsupported)->toBe(1)
        ->and($imageModel->refresh()->provider_status)->toBe(ModelProviderStatus::Unsupported)
        ->and($imageModel->isAvailableForNewRequests())->toBeFalse();
});

test('недоступность цен оставляет каталог на прежних данных', function (): void {
    $imageModel = ImageModel::factory()->create(['model_code' => 'fal-ai/nano-banana-2']);

    Http::fake([
        'fal.test/v1/models/pricing*' => Http::response(status: 500),
        'fal.test/v1/models?*' => Http::response(['models' => [catalogModel('fal-ai/nano-banana-2')], 'has_more' => false, 'next_cursor' => null]),
    ]);

    $result = app(SyncImageModels::class)->handle();

    expect($result->isProviderAvailable)->toBeFalse()
        ->and($result->created)->toBe(0)
        ->and($imageModel->refresh()->provider_unit_price)->toBe(400_000)
        ->and($imageModel->provider_status)->toBe(ModelProviderStatus::Available);
});

test('ограничения размера из схемы сохраняются в каталоге', function (): void {
    fakeImageProviderCatalog([catalogModel(
        endpointId: 'fal-ai/nano-banana-2',
        properties: [
            'image_size' => [
                'enum' => ['square_hd'],
                'x-fal' => ['min_area' => 1048576, 'max_area' => 4194304, 'multiple_of' => 16],
            ],
            'num_images' => ['type' => 'integer', 'maximum' => 4],
        ],
    )]);

    app(SyncImageModels::class)->handle();

    $imageModel = ImageModel::query()->where('model_code', 'fal-ai/nano-banana-2')->firstOrFail();

    expect($imageModel->size_limits?->minArea)->toBe(1048576)
        ->and($imageModel->size_limits?->maxArea)->toBe(4194304)
        ->and($imageModel->size_limits?->multipleOf)->toBe(16);
});

test('отсутствие ограничений размера модель не отбраковывает', function (): void {
    fakeImageProviderCatalog([catalogModel('fal-ai/nano-banana-2')]);

    $result = app(SyncImageModels::class)->handle();

    $imageModel = ImageModel::query()->where('model_code', 'fal-ai/nano-banana-2')->firstOrFail();

    expect($result->created)->toBe(1)
        ->and($result->unsupported)->toBe(0)
        ->and($imageModel->size_limits)->toBeNull();
});

test('модель, пропавшая у провайдера, помечается недоступной', function (): void {
    $imageModel = ImageModel::factory()->create(['model_code' => 'fal-ai/nano-banana-2']);

    fakeImageProviderCatalog([]);

    $result = app(SyncImageModels::class)->handle();

    expect($result->missing)->toBe(1)
        ->and($imageModel->refresh()->provider_status)->toBe(ModelProviderStatus::Missing)
        ->and($imageModel->isAvailableForNewRequests())->toBeFalse();
});

test('устаревшая у провайдера модель помечается устаревшей', function (): void {
    fakeImageProviderCatalog([catalogModel('fal-ai/nano-banana-2', status: 'deprecated')]);

    app(SyncImageModels::class)->handle();

    $imageModel = ImageModel::query()->where('model_code', 'fal-ai/nano-banana-2')->firstOrFail();

    expect($imageModel->provider_status)->toBe(ModelProviderStatus::Deprecated)
        ->and($imageModel->isAvailableForNewRequests())->toBeFalse();
});

test('формула оставляет пользователю только те значения параметров, цену которых приложение знает', function (): void {
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => [
            'formula' => 'matrix',
            'expected_unit' => 'units',
            'expected_price' => '0.4',
            'matrix' => [
                ['when' => ['image_size' => '1024x1024', 'quality' => 'high'], 'units' => 500],
            ],
            'values' => [
                'image_size' => ['1024x1024', '1920x1080'],
                'quality' => ['low', 'high'],
            ],
        ],
    ]);

    fakeImageProviderCatalog([catalogModel(
        endpointId: 'fal-ai/nano-banana-2',
        properties: [
            'image_size' => ['enum' => ['square_hd', 'landscape_16_9', 'portrait_4_3']],
            'output_format' => ['enum' => ['png', 'jpeg']],
        ],
    )]);

    app(SyncImageModels::class)->handle();

    $imageModel = ImageModel::query()->where('model_code', 'fal-ai/nano-banana-2')->firstOrFail();

    expect($imageModel->parameter(ImageParameter::ImageSize)?->values)->toBe(['1024x1024', '1920x1080'])
        ->and($imageModel->parameter(ImageParameter::Quality)?->values)->toBe(['low', 'high'])
        ->and($imageModel->parameter(ImageParameter::OutputFormat)?->values)->toBe(['png', 'jpeg']);
});

test('модель с таблицей единиц импортируется, даже если размер из схемы не выводится', function (): void {
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => [
            'formula' => 'matrix',
            'expected_unit' => 'units',
            'expected_price' => '0.4',
            'matrix' => [['when' => ['quality' => 'high'], 'units' => 500]],
            'values' => ['quality' => ['high']],
        ],
    ]);

    fakeImageProviderCatalog([catalogModel(
        endpointId: 'fal-ai/nano-banana-2',
        properties: ['output_format' => ['enum' => ['png']]],
    )]);

    $result = app(SyncImageModels::class)->handle();

    expect($result->created)->toBe(1)
        ->and(ImageModel::query()->where('model_code', 'fal-ai/nano-banana-2')->firstOrFail()->isAvailableForNewRequests())
        ->toBeFalse();
});

test('модель без формулы расчёта в каталог не импортируется', function (): void {
    Config::set('fal.pricing', []);

    fakeImageProviderCatalog([catalogModel('fal-ai/nano-banana-2')]);

    $result = app(SyncImageModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and($result->unsupported)->toBe(0)
        ->and(ImageModel::query()->count())->toBe(0);
});

test('модель, размер которой из параметров не выводится, не импортируется, когда цена зависит от площади', function (): void {
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => ['formula' => 'per_area', 'expected_unit' => 'megapixels', 'expected_price' => '0.003'],
    ]);

    fakeImageProviderCatalog([catalogModel(
        endpointId: 'fal-ai/nano-banana-2',
        properties: ['output_format' => ['enum' => ['png']]],
    )]);

    $result = app(SyncImageModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and(ImageModel::query()->count())->toBe(0);
});

test('ранее импортированная модель при утрате поддержки сохраняется для истории', function (): void {
    $imageModel = ImageModel::factory()->create([
        'model_code' => 'fal-ai/nano-banana-2',
        'is_active' => true,
    ]);

    Config::set('fal.pricing', []);

    fakeImageProviderCatalog([catalogModel('fal-ai/nano-banana-2')]);

    $result = app(SyncImageModels::class)->handle();

    $imageModel->refresh();

    expect($result->unsupported)->toBe(1)
        ->and($result->created)->toBe(0)
        ->and($imageModel->provider_status)->toBe(ModelProviderStatus::Unsupported)
        ->and($imageModel->isAvailableForNewRequests())->toBeFalse()
        ->and($imageModel->price_rule?->expectedUnitPrice)->toBe(400_000);
});

test('модель, убранная из перечня, теряет признак перечня и остаётся в каталоге', function (): void {
    $removed = ImageModel::factory()->create(['model_code' => 'fal-ai/removed-model']);

    fakeImageProviderCatalog([catalogModel('fal-ai/nano-banana-2')]);

    $result = app(SyncImageModels::class)->handle();

    expect($result->unlisted)->toBe(1)
        ->and($removed->refresh()->is_listed)->toBeFalse()
        ->and($removed->isAvailableForNewRequests())->toBeFalse()
        ->and(ImageModel::query()->count())->toBe(2);
});

test('недоступность провайдера оставляет каталог на прежних данных', function (): void {
    $imageModel = ImageModel::factory()->create(['model_code' => 'fal-ai/nano-banana-2']);

    Http::fake(['fal.test/*' => Http::failedConnection()]);

    $result = app(SyncImageModels::class)->handle();

    expect($result->isProviderAvailable)->toBeFalse()
        ->and($result->created)->toBe(0)
        ->and($imageModel->refresh()->price_rule?->expectedUnitPrice)->toBe(400_000)
        ->and($imageModel->provider_status)->toBe(ModelProviderStatus::Available);
});

test('консольная команда наполняет каталог и сообщает счётчики', function (): void {
    Config::set('fal.image_models', ['fal-ai/nano-banana-2', 'fal-ai/flux-2-pro']);

    ImageModel::factory()->create(['model_code' => 'fal-ai/flux-2-pro']);

    fakeImageProviderCatalog([catalogModel('fal-ai/nano-banana-2')]);

    $this->artisan('image-models:sync')
        ->expectsOutputToContain('создано 1, обновлено 0, недоступно 1, не поддерживается 0, снято с перечня 0')
        ->assertSuccessful();

    expect(ImageModel::query()->count())->toBe(2);
});

test('синхронизация заполняет единицу и цену у всех моделей перечня', function (): void {
    $falConfig = require base_path('config/fal.php');

    Config::set('fal.image_models', $falConfig['image_models']);
    Config::set('fal.pricing', $falConfig['pricing']);

    $models = [];
    $prices = [];

    foreach ($falConfig['image_models'] as $modelCode) {
        $isEdit = str_ends_with(haystack: $modelCode, needle: '/edit')
            || str_ends_with(haystack: $modelCode, needle: '/image-to-image');

        $models[] = catalogModel(
            endpointId: $modelCode,
            category: $isEdit ? 'image-to-image' : 'text-to-image',
            properties: $isEdit
                ? ['image_urls' => ['type' => 'array'], 'image_size' => ['enum' => ['square_hd']], 'num_images' => ['type' => 'integer', 'maximum' => 4]]
                : null,
        );

        $prices[] = [
            'endpoint_id' => $modelCode,
            'unit' => $falConfig['pricing'][$modelCode]['expected_unit'],
            'unit_price' => $falConfig['pricing'][$modelCode]['expected_price'],
        ];
    }

    fakeImageProviderCatalog(models: $models, prices: $prices);

    $this->artisan('image-models:sync')->assertSuccessful();

    $withoutProviderPrice = ImageModel::query()
        ->where(function ($query): void {
            $query->whereNull('provider_unit_price')->orWhereNull('provider_billing_unit');
        })
        ->pluck('model_code')
        ->all();

    expect(ImageModel::query()->count())->toBe(count($falConfig['image_models']))
        ->and($withoutProviderPrice)->toBeEmpty();
});

test('консольная команда сообщает о недоступности провайдера', function (): void {
    Http::fake(['fal.test/*' => Http::failedConnection()]);

    $this->artisan('image-models:sync')
        ->expectsOutputToContain('Провайдер недоступен')
        ->assertFailed();
});

test('синхронизация каталога изображений стоит в расписании', function (): void {
    $names = array_map(
        static fn (Event $event): string => (string) $event->description,
        app(Schedule::class)->events(),
    );

    expect($names)->toContain('image-models:sync');
});

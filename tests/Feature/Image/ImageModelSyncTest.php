<?php

declare(strict_types=1);

use App\Actions\Image\SyncImageModels;
use App\Enums\ImageBillingUnit;
use App\Enums\ImageGenerationMode;
use App\Enums\ImageParameter;
use App\Enums\MediaSourceImageField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Models\ImageModel;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Config::set('fal.key', 'test-key');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('billing.usd_rate_kopecks', 10000);
    Config::set('fal.image_models', ['fal-ai/nano-banana-2']);
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => ['unit' => 'image', 'price' => '0.04'],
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
 * Ответ платформы с моделями. Провайдер отдаёт их постранично.
 *
 * @param  array<int, array<string, mixed>>  $models
 */
function fakeImageProviderCatalog(array $models, bool $paginated = false): void
{
    if (! $paginated) {
        Http::fake(['fal.test/v1/models*' => Http::response(['models' => $models, 'has_more' => false, 'next_cursor' => null])]);

        return;
    }

    Http::fake([
        'fal.test/v1/models*' => Http::sequence()
            ->push(['models' => array_slice(array: $models, offset: 0, length: 1), 'has_more' => true, 'next_cursor' => 'page-2'])
            ->push(['models' => array_slice(array: $models, offset: 1), 'has_more' => false, 'next_cursor' => null]),
    ]);
}

test('новая модель перечня создаётся выключенной с правилом расчёта и параметрами', function (): void {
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
        ->and($imageModel->billingUnit())->toBe(ImageBillingUnit::Image)
        ->and($imageModel->price_rule?->price)->toBe(400_000)
        ->and($imageModel->max_images)->toBe(4)
        ->and($imageModel->is_listed)->toBeTrue()
        ->and($imageModel->is_active)->toBeFalse()
        ->and($imageModel->synced_at)->not->toBeNull()
        ->and($imageModel->parameter(ImageParameter::ImageSize)?->values)->toBe(['square_hd', 'landscape_16_9']);
});

test('модель изменения сохраняет поле, которым принимает исходное изображение', function (): void {
    Config::set('fal.image_models', ['fal-ai/nano-banana-2/edit']);
    Config::set('fal.pricing', ['fal-ai/nano-banana-2/edit' => ['unit' => 'image', 'price' => '0.04']]);

    fakeImageProviderCatalog([catalogModel(
        endpointId: 'fal-ai/nano-banana-2/edit',
        category: 'image-to-image',
        properties: ['image_urls' => ['type' => 'array'], 'image_size' => ['enum' => ['square_hd']]],
    )]);

    app(SyncImageModels::class)->handle();

    $imageModel = ImageModel::query()->where('model_code', 'fal-ai/nano-banana-2/edit')->firstOrFail();

    expect($imageModel->mode)->toBe(ImageGenerationMode::ImageEdit)
        ->and($imageModel->source_image_field)->toBe(MediaSourceImageField::Multiple)
        ->and($imageModel->isAvailableForNewRequests())->toBeFalse();
});

test('перечень длиннее страницы провайдера дочитывается до конца', function (): void {
    Config::set('fal.image_models', ['fal-ai/nano-banana-2', 'fal-ai/flux-1/schnell']);
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => ['unit' => 'image', 'price' => '0.04'],
        'fal-ai/flux-1/schnell' => ['unit' => 'megapixel', 'price' => '0.003'],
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

    Config::set('fal.pricing', ['fal-ai/nano-banana-2' => ['unit' => 'image', 'price' => '0.08']]);

    fakeImageProviderCatalog([catalogModel('fal-ai/nano-banana-2')]);

    $result = app(SyncImageModels::class)->handle();

    $imageModel->refresh();

    expect($result->created)->toBe(0)
        ->and($result->updated)->toBe(1)
        ->and($imageModel->is_active)->toBeTrue()
        ->and($imageModel->markup_percent)->toBe(40)
        ->and($imageModel->name)->toBe('Наше название')
        ->and($imageModel->description)->toBe('Наше описание')
        ->and($imageModel->sort_order)->toBe(7)
        ->and($imageModel->price_rule?->price)->toBe(800_000);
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

test('правило оставляет пользователю только те значения параметров, цену которых приложение знает', function (): void {
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => [
            'unit' => 'image',
            'price' => '0.4',
            'matrix' => [
                ['when' => ['image_size' => '1024x1024', 'quality' => 'high'], 'price' => '0.2'],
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

test('модель с ценовой таблицей импортируется, даже если размер из схемы не выводится', function (): void {
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => [
            'unit' => 'image',
            'price' => '0.4',
            'matrix' => [['when' => ['quality' => 'high'], 'price' => '0.2']],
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

test('модель без правила расчёта в каталог не импортируется', function (): void {
    Config::set('fal.pricing', []);

    fakeImageProviderCatalog([catalogModel('fal-ai/nano-banana-2')]);

    $result = app(SyncImageModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and($result->unsupported)->toBe(0)
        ->and(ImageModel::query()->count())->toBe(0);
});

test('модель, размер которой из параметров не выводится, не импортируется, когда цена зависит от площади', function (): void {
    Config::set('fal.pricing', ['fal-ai/nano-banana-2' => ['unit' => 'megapixel', 'price' => '0.003']]);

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
        ->and($imageModel->price_rule?->price)->toBe(400_000);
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
        ->and($imageModel->refresh()->price_rule?->price)->toBe(400_000)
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

test('консольная команда сообщает о недоступности провайдера', function (): void {
    Http::fake(['fal.test/*' => Http::failedConnection()]);

    $this->artisan('image-models:sync')
        ->expectsOutputToContain('Провайдер недоступен')
        ->assertFailed();
});

test('синхронизация каталога изображений стоит в расписании', function (): void {
    $events = collect(app(Schedule::class)->events())
        ->map(fn ($event): string => (string) $event->command);

    expect($events->contains(fn (string $command): bool => str_contains($command, 'image-models:sync')))->toBeTrue();
});

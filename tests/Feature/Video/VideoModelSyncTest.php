<?php

declare(strict_types=1);

use App\Actions\Video\SyncVideoModels;
use App\Enums\MediaParameterForm;
use App\Enums\MediaSourceFileField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Enums\VideoGenerationMode;
use App\Enums\VideoParameter;
use App\Enums\VideoPriceFormula;
use App\Models\VideoModel;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    Config::set('fal.key', 'test-key');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('billing.usd_rate_kopecks', 10000);
    Config::set('fal.video_models', ['fal-ai/veo-test']);
    Config::set('fal.video_pricing', [
        'fal-ai/veo-test' => ['formula' => 'per_second', 'expected_unit' => 'seconds', 'expected_price' => '0.40'],
    ]);

    Http::preventStrayRequests();
});

/**
 * Модель видео у провайдера вместе со схемой входа.
 *
 * @param  array<string, mixed>|null  $properties
 * @return array<string, mixed>
 */
function videoCatalogModel(
    string $endpointId,
    string $category = 'text-to-video',
    string $status = 'active',
    ?array $properties = null,
): array {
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
                            'duration' => ['type' => 'string', 'enum' => ['4s', '6s', '8s']],
                            'resolution' => ['type' => 'string', 'enum' => ['720p', '1080p']],
                            'generate_audio' => ['type' => 'boolean'],
                        ],
                    ],
                ],
            ],
        ],
    ];
}

/**
 * Ответ платформы с моделями видео и их ценами.
 *
 * @param  array<int, array<string, mixed>>  $models
 */
function fakeVideoProviderCatalog(array $models, string $unit = 'seconds', string $unitPrice = '0.40'): void
{
    $prices = array_map(
        static fn (array $model): array => [
            'endpoint_id' => $model['endpoint_id'],
            'unit' => $unit,
            'unit_price' => $unitPrice,
        ],
        $models,
    );

    Http::fake([
        'fal.test/v1/models/pricing*' => Http::response(['prices' => $prices, 'has_more' => false, 'next_cursor' => null]),
        'fal.test/v1/models?*' => Http::response(['models' => $models, 'has_more' => false, 'next_cursor' => null]),
    ]);
}

test('синхронизация создаёт запись каталога с данными провайдера и формулой приложения', function (): void {
    fakeVideoProviderCatalog([videoCatalogModel('fal-ai/veo-test')]);

    $result = app(SyncVideoModels::class)->handle();

    $videoModel = VideoModel::query()->firstOrFail();

    expect($result->isProviderAvailable)->toBeTrue()
        ->and($result->created)->toBe(1)
        ->and($videoModel->provider)->toBe(ModelProvider::Fal)
        ->and($videoModel->model_code)->toBe('fal-ai/veo-test')
        ->and($videoModel->mode)->toBe(VideoGenerationMode::TextToVideo)
        ->and($videoModel->provider_name)->toBe('Название fal-ai/veo-test')
        ->and($videoModel->provider_status)->toBe(ModelProviderStatus::Available)
        ->and($videoModel->is_listed)->toBeTrue()
        ->and($videoModel->is_active)->toBeFalse()
        ->and($videoModel->provider_billing_unit)->toBe('seconds')
        ->and($videoModel->provider_unit_price)->toBe(4_000_000)
        ->and($videoModel->price_rule?->formula)->toBe(VideoPriceFormula::PerSecond)
        ->and($videoModel->synced_at)->not->toBeNull();
});

test('режим выводится из категории провайдера вместе с полем исходного файла', function (
    string $category,
    VideoGenerationMode $mode,
    ?MediaSourceFileField $field,
): void {
    Config::set('fal.video_models', ['fal-ai/mode-test']);
    Config::set('fal.video_pricing', [
        'fal-ai/mode-test' => ['formula' => 'per_second', 'expected_unit' => 'seconds', 'expected_price' => '0.40'],
    ]);

    fakeVideoProviderCatalog([videoCatalogModel(
        endpointId: 'fal-ai/mode-test',
        category: $category,
        properties: [
            'duration' => ['type' => 'string', 'enum' => ['5', '10']],
            'image_url' => ['type' => 'string'],
            'video_url' => ['type' => 'string'],
        ],
    )]);

    app(SyncVideoModels::class)->handle();

    $videoModel = VideoModel::query()->firstOrFail();

    expect($videoModel->mode)->toBe($mode)
        ->and($videoModel->source_file_field)->toBe($field);
})->with([
    'создание по тексту' => ['text-to-video', VideoGenerationMode::TextToVideo, null],
    'оживление изображения' => ['image-to-video', VideoGenerationMode::ImageToVideo, MediaSourceFileField::ImageUrl],
    'изменение видео' => ['video-to-video', VideoGenerationMode::VideoToVideo, MediaSourceFileField::VideoUrl],
]);

test('допустимые длительности читаются из всех форм, которыми их объявляет провайдер', function (
    array $duration,
    array $expected,
): void {
    fakeVideoProviderCatalog([videoCatalogModel(
        endpointId: 'fal-ai/veo-test',
        properties: ['duration' => $duration],
    )]);

    app(SyncVideoModels::class)->handle();

    expect(VideoModel::query()->firstOrFail()->parameter(VideoParameter::Duration)?->values)->toBe($expected);
})->with([
    'строки с суффиксом' => [['type' => 'string', 'enum' => ['4s', '6s', '8s']], ['4s', '6s', '8s']],
    'строки-цифры' => [['type' => 'string', 'enum' => ['5', '10']], ['5', '10']],
    'числовое перечисление' => [['type' => 'integer', 'enum' => [2, 3, 4]], ['2', '3', '4']],
    'диапазон границ' => [['type' => 'integer', 'minimum' => 3, 'maximum' => 6], ['3', '4', '5', '6']],
    'значение без числа отбрасывается' => [['type' => 'string', 'enum' => ['auto', '5']], ['5']],
]);

test('форма значения переносится из объявленного схемой типа', function (): void {
    fakeVideoProviderCatalog([videoCatalogModel(
        endpointId: 'fal-ai/veo-test',
        properties: [
            'duration' => ['type' => 'integer', 'enum' => [5, 10]],
            'resolution' => ['type' => 'string', 'enum' => ['720p']],
            'generate_audio' => ['type' => 'boolean'],
        ],
    )]);

    app(SyncVideoModels::class)->handle();

    $videoModel = VideoModel::query()->firstOrFail();

    expect($videoModel->parameter(VideoParameter::Duration)?->form)->toBe(MediaParameterForm::Number)
        ->and($videoModel->parameter(VideoParameter::Resolution)?->form)->toBe(MediaParameterForm::Text)
        ->and($videoModel->parameter(VideoParameter::GenerateAudio)?->form)->toBe(MediaParameterForm::Flag);
});

test('модель без формулы количества единиц в каталог не импортируется', function (): void {
    Config::set('fal.video_pricing', []);

    fakeVideoProviderCatalog([videoCatalogModel('fal-ai/veo-test')]);

    $result = app(SyncVideoModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and(VideoModel::query()->count())->toBe(0);
});

test('модель без цены провайдера в каталог не импортируется', function (): void {
    Http::fake([
        'fal.test/v1/models/pricing*' => Http::response(['prices' => [], 'has_more' => false, 'next_cursor' => null]),
        'fal.test/v1/models?*' => Http::response([
            'models' => [videoCatalogModel('fal-ai/veo-test')],
            'has_more' => false,
            'next_cursor' => null,
        ]),
    ]);

    $result = app(SyncVideoModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and(VideoModel::query()->count())->toBe(0);
});

test('модель режима с исходным файлом без поля для него в каталог не импортируется', function (): void {
    fakeVideoProviderCatalog([videoCatalogModel(
        endpointId: 'fal-ai/veo-test',
        category: 'image-to-video',
        properties: ['duration' => ['type' => 'string', 'enum' => ['5']]],
    )]);

    $result = app(SyncVideoModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and(VideoModel::query()->count())->toBe(0);
});

test('модель без выводимой длительности в каталог не импортируется', function (): void {
    fakeVideoProviderCatalog([videoCatalogModel(
        endpointId: 'fal-ai/veo-test',
        properties: ['resolution' => ['type' => 'string', 'enum' => ['720p']]],
    )]);

    $result = app(SyncVideoModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and(VideoModel::query()->count())->toBe(0);
});

test('модель изменения видео без поля длительности импортируется: длина берётся из исходного ролика', function (): void {
    fakeVideoProviderCatalog([videoCatalogModel(
        endpointId: 'fal-ai/veo-test',
        category: 'video-to-video',
        properties: [
            'video_url' => ['type' => 'string'],
            'resolution' => ['type' => 'string', 'enum' => ['720p', '1080p']],
        ],
    )]);

    $result = app(SyncVideoModels::class)->handle();

    $videoModel = VideoModel::query()->firstOrFail();

    expect($result->created)->toBe(1)
        ->and($videoModel->mode)->toBe(VideoGenerationMode::VideoToVideo)
        ->and($videoModel->parameter(VideoParameter::Duration))->toBeNull();
});

test('расчёт по токенам требует разрешения и соотношения сторон', function (array $properties, int $created): void {
    Config::set('fal.video_pricing', [
        'fal-ai/veo-test' => [
            'formula' => 'per_kilotoken',
            'expected_unit' => '1000 tokens',
            'expected_price' => '0.014',
            'frames_per_second' => 24,
        ],
    ]);

    fakeVideoProviderCatalog(
        models: [videoCatalogModel(endpointId: 'fal-ai/veo-test', properties: $properties)],
        unit: '1000 tokens',
        unitPrice: '0.014',
    );

    expect(app(SyncVideoModels::class)->handle()->created)->toBe($created);
})->with([
    'размер кадра выводится' => [[
        'duration' => ['type' => 'string', 'enum' => ['5']],
        'resolution' => ['type' => 'string', 'enum' => ['720p']],
        'aspect_ratio' => ['type' => 'string', 'enum' => ['16:9']],
    ], 1],
    'без соотношения сторон размер кадра неизвестен' => [[
        'duration' => ['type' => 'string', 'enum' => ['5']],
        'resolution' => ['type' => 'string', 'enum' => ['720p']],
    ], 0],
]);

test('правило оставляет пользователю только значения с известной ценой', function (): void {
    Config::set('fal.video_pricing', [
        'fal-ai/veo-test' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.40',
            'values' => ['resolution' => ['720p']],
        ],
    ]);

    fakeVideoProviderCatalog([videoCatalogModel('fal-ai/veo-test')]);

    app(SyncVideoModels::class)->handle();

    expect(VideoModel::query()->firstOrFail()->parameter(VideoParameter::Resolution)?->values)->toBe(['720p']);
});

test('повторная синхронизация обновляет данные провайдера и не трогает настройки администратора', function (): void {
    $videoModel = VideoModel::factory()->create([
        'model_code' => 'fal-ai/veo-test',
        'provider_name' => 'Старое название',
        'is_active' => true,
        'markup_percent' => 40,
        'name' => 'Наше название',
        'description' => 'Наше описание',
        'sort_order' => 7,
    ]);

    fakeVideoProviderCatalog([videoCatalogModel('fal-ai/veo-test')]);

    $result = app(SyncVideoModels::class)->handle();

    $videoModel->refresh();

    expect($result->created)->toBe(0)
        ->and($result->updated)->toBe(1)
        ->and($videoModel->provider_name)->toBe('Название fal-ai/veo-test')
        ->and($videoModel->is_active)->toBeTrue()
        ->and($videoModel->markup_percent)->toBe(40)
        ->and($videoModel->name)->toBe('Наше название')
        ->and($videoModel->description)->toBe('Наше описание')
        ->and($videoModel->sort_order)->toBe(7);
});

test('модель, убранная из перечня приложения, теряет признак перечня', function (): void {
    VideoModel::factory()->create(['model_code' => 'fal-ai/removed']);

    fakeVideoProviderCatalog([videoCatalogModel('fal-ai/veo-test')]);

    $result = app(SyncVideoModels::class)->handle();

    $removed = VideoModel::query()->where(column: 'model_code', operator: '=', value: 'fal-ai/removed')->firstOrFail();

    expect($result->unlisted)->toBe(1)
        ->and($removed->is_listed)->toBeFalse()
        ->and($removed->isAvailableForNewRequests())->toBeFalse();
});

test('модель, которой у провайдера нет, помечается отсутствующей', function (): void {
    VideoModel::factory()->create(['model_code' => 'fal-ai/veo-test']);

    fakeVideoProviderCatalog([]);

    $result = app(SyncVideoModels::class)->handle();

    $videoModel = VideoModel::query()->firstOrFail();

    expect($result->missing)->toBe(1)
        ->and($videoModel->provider_status)->toBe(ModelProviderStatus::Missing)
        ->and($videoModel->isAvailableForNewRequests())->toBeFalse();
});

test('устаревшая у провайдера модель становится недоступной для новых запросов', function (): void {
    fakeVideoProviderCatalog([videoCatalogModel(endpointId: 'fal-ai/veo-test', status: 'deprecated')]);

    app(SyncVideoModels::class)->handle();

    $videoModel = VideoModel::query()->firstOrFail();

    expect($videoModel->provider_status)->toBe(ModelProviderStatus::Deprecated)
        ->and($videoModel->isAvailableForNewRequests())->toBeFalse();
});

test('недоступность провайдера оставляет каталог на прежних данных', function (): void {
    VideoModel::factory()->create(['model_code' => 'fal-ai/veo-test', 'provider_name' => 'Прежнее название']);

    Http::fake(['fal.test/*' => Http::failedConnection()]);

    $result = app(SyncVideoModels::class)->handle();

    expect($result->isProviderAvailable)->toBeFalse()
        ->and(VideoModel::query()->firstOrFail()->provider_name)->toBe('Прежнее название');
});

test('расхождение цены провайдера с объявленной формулой уходит предупреждением', function (): void {
    Log::spy();

    fakeVideoProviderCatalog(models: [videoCatalogModel('fal-ai/veo-test')], unitPrice: '0.55');

    app(SyncVideoModels::class)->handle();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message): bool => str_contains(
            haystack: $message,
            needle: 'Единица или цена провайдера разошлись',
        ))
        ->once();
});

test('команда синхронизации каталога видео стоит в расписании', function (): void {
    $commands = array_map(
        static fn (object $event): string => (string) ($event->command ?? ''),
        app(Schedule::class)->events(),
    );

    $scheduled = array_filter(
        array: $commands,
        callback: static fn (string $command): bool => str_contains(haystack: $command, needle: 'video-models:sync'),
    );

    expect($scheduled)->not->toBeEmpty();
});

test('консольная команда наполняет каталог и сообщает итог', function (): void {
    fakeVideoProviderCatalog([videoCatalogModel('fal-ai/veo-test')]);

    $this->artisan('video-models:sync')
        ->expectsOutputToContain('Каталог синхронизирован')
        ->assertSuccessful();

    expect(VideoModel::query()->count())->toBe(1);
});

test('консольная команда сообщает о недоступности провайдера отказом', function (): void {
    Http::fake(['fal.test/*' => Http::failedConnection()]);

    $this->artisan('video-models:sync')
        ->expectsOutputToContain('Провайдер недоступен')
        ->assertFailed();
});

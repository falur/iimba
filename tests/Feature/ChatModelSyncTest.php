<?php

declare(strict_types=1);

use App\Actions\Chat\SyncChatModels;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Models\ChatModel;
use App\Models\Setting;
use App\Support\ApplicationSettings;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Config::set('openrouter.key', 'test-key');
    Config::set('openrouter.base_url', 'https://provider.test/api/v1');
    Config::set('openrouter.proxy', 'http://proxy.test:4888');
    Config::set('billing.usd_rate_kopecks', 10000);
    Config::set('openrouter.chat_models', ['deepseek/deepseek-v4-flash-0731', 'anthropic/claude-opus-5']);

    Http::preventStrayRequests();
});

/**
 * Элемент каталога провайдера.
 *
 * @return array<string, mixed>
 */
function catalogItem(string $id, string $name = 'Название', bool $isDeprecated = false): array
{
    $item = [
        'id' => $id,
        'name' => $name,
        'description' => 'Описание провайдера',
        'context_length' => 200000,
        'architecture' => ['output_modalities' => ['text']],
        'pricing' => ['prompt' => '0.0000003', 'completion' => '0.0000015'],
    ];

    if ($isDeprecated) {
        $item['deprecated'] = '2026-12-01';
    }

    return $item;
}

/**
 * @param  array<int, array<string, mixed>>  $items
 */
function fakeProviderCatalog(array $items): void
{
    Http::fake([
        'provider.test/api/v1/models' => Http::response(['data' => $items]),
    ]);
}

test('новая модель перечня создаётся выключенной с ценами и окном контекста', function (): void {
    fakeProviderCatalog([catalogItem('deepseek/deepseek-v4-flash-0731', 'DeepSeek Flash')]);

    $result = app(SyncChatModels::class)->handle();

    $chatModel = ChatModel::query()->where('model_code', 'deepseek/deepseek-v4-flash-0731')->firstOrFail();

    expect($result->isProviderAvailable)->toBeTrue()
        ->and($result->created)->toBe(1)
        ->and($result->updated)->toBe(0)
        ->and($chatModel->provider)->toBe(ModelProvider::OpenRouter)
        ->and($chatModel->provider_name)->toBe('DeepSeek Flash')
        ->and($chatModel->provider_status)->toBe(ModelProviderStatus::Available)
        ->and($chatModel->is_listed)->toBeTrue()
        ->and($chatModel->is_active)->toBeFalse()
        ->and($chatModel->context_length)->toBe(200000)
        ->and($chatModel->input_price_per_million_tokens)->toBe(3_000_000)
        ->and($chatModel->output_price_per_million_tokens)->toBe(15_000_000)
        ->and($chatModel->synced_at)->not->toBeNull()
        ->and($chatModel->isAvailableForNewRequests())->toBeFalse();
});

test('синхронизация импортирует актуальные модели основных провайдеров', function (): void {
    Config::set('openrouter.chat_models', (require base_path('config/openrouter.php'))['chat_models']);

    $modelCodes = Config::get('openrouter.chat_models');
    fakeProviderCatalog(array_map(static fn (string $modelCode): array => catalogItem($modelCode), $modelCodes));

    $result = app(SyncChatModels::class)->handle();
    $importedModelCodes = ChatModel::query()->pluck('model_code')->all();

    expect($result->created)->toBe(count($modelCodes))
        ->and($result->missing)->toBe(0);

    expect($importedModelCodes)->toContain(
        'anthropic/claude-fable-5.1',
        'anthropic/claude-opus-5.5',
        'anthropic/claude-sonnet-5',
        'openai/gpt-6-astra',
        'openai/gpt-6-sol',
        'openai/gpt-5.6-terra',
        'openai/gpt-6-luna',
        'deepseek/deepseek-v4.1-flash',
        'qwen/qwen3.8-max-prime',
        'google/gemini-3.8-flash',
        'x-ai/grok-4.7',
        'moonshotai/kimi-k3',
        'mistralai/mistral-medium-3-5',
    );
});

test('синхронизация обновляет данные провайдера и не затирает наши поля', function (): void {
    $chatModel = ChatModel::factory()->create([
        'model_code' => 'anthropic/claude-opus-5',
        'provider_name' => 'Старое название',
        'input_price_per_million_tokens' => 1,
        'output_price_per_million_tokens' => 2,
        'is_active' => true,
        'markup_percent' => 150,
        'name' => 'Наше название',
        'description' => 'Наше описание',
        'sort_order' => 5,
    ]);

    fakeProviderCatalog([catalogItem('anthropic/claude-opus-5', 'Новое название')]);

    $result = app(SyncChatModels::class)->handle();
    $chatModel->refresh();

    expect($result->created)->toBe(0)
        ->and($result->updated)->toBe(1)
        ->and($chatModel->provider_name)->toBe('Новое название')
        ->and($chatModel->input_price_per_million_tokens)->toBe(3_000_000)
        ->and($chatModel->is_active)->toBeTrue()
        ->and($chatModel->markup_percent)->toBe(150)
        ->and($chatModel->name)->toBe('Наше название')
        ->and($chatModel->description)->toBe('Наше описание')
        ->and($chatModel->sort_order)->toBe(5);
});

test('модель перечня, пропавшая у провайдера, становится недоступной', function (): void {
    $chatModel = ChatModel::factory()->create([
        'model_code' => 'anthropic/claude-opus-5',
        'is_active' => true,
    ]);

    fakeProviderCatalog([catalogItem('deepseek/deepseek-v4-flash-0731')]);

    $result = app(SyncChatModels::class)->handle();
    $chatModel->refresh();

    expect($result->missing)->toBe(1)
        ->and($chatModel->provider_status)->toBe(ModelProviderStatus::Missing)
        ->and($chatModel->is_listed)->toBeTrue()
        ->and($chatModel->is_active)->toBeTrue()
        ->and($chatModel->isAvailableForNewRequests())->toBeFalse();
});

test('объявленная устаревшей модель получает соответствующий статус', function (): void {
    fakeProviderCatalog([catalogItem('anthropic/claude-opus-5', isDeprecated: true)]);

    app(SyncChatModels::class)->handle();

    $chatModel = ChatModel::query()->where('model_code', 'anthropic/claude-opus-5')->firstOrFail();

    expect($chatModel->provider_status)->toBe(ModelProviderStatus::Deprecated)
        ->and($chatModel->isAvailableForNewRequests())->toBeFalse();
});

test('модель, убранная из перечня приложения, теряет признак перечня, но остаётся в каталоге', function (): void {
    $removed = ChatModel::factory()->create([
        'model_code' => 'openai/gpt-5.6-luna',
        'is_active' => true,
    ]);

    fakeProviderCatalog([catalogItem('deepseek/deepseek-v4-flash-0731')]);

    $result = app(SyncChatModels::class)->handle();
    $removed->refresh();

    expect($result->unlisted)->toBe(1)
        ->and($removed->exists)->toBeTrue()
        ->and($removed->is_listed)->toBeFalse()
        ->and($removed->isAvailableForNewRequests())->toBeFalse();
});

test('недоступность провайдера оставляет каталог на прежних данных', function (): void {
    $chatModel = ChatModel::factory()->create([
        'model_code' => 'anthropic/claude-opus-5',
        'provider_name' => 'Прежнее название',
        'input_price_per_million_tokens' => 777,
    ]);

    Http::fake(['provider.test/*' => Http::failedConnection()]);

    $result = app(SyncChatModels::class)->handle();
    $chatModel->refresh();

    expect($result->isProviderAvailable)->toBeFalse()
        ->and($result->created)->toBe(0)
        ->and($chatModel->provider_name)->toBe('Прежнее название')
        ->and($chatModel->input_price_per_million_tokens)->toBe(777)
        ->and($chatModel->provider_status)->toBe(ModelProviderStatus::Available);
});

test('доступность модели для нового запроса складывается из трёх признаков', function (): void {
    expect(ChatModel::factory()->make()->isAvailableForNewRequests())->toBeTrue()
        ->and(ChatModel::factory()->inactive()->make()->isAvailableForNewRequests())->toBeFalse()
        ->and(ChatModel::factory()->unlisted()->make()->isAvailableForNewRequests())->toBeFalse()
        ->and(ChatModel::factory()->providerStatus(ModelProviderStatus::Missing)->make()->isAvailableForNewRequests())->toBeFalse()
        ->and(ChatModel::factory()->providerStatus(ModelProviderStatus::Deprecated)->make()->isAvailableForNewRequests())->toBeFalse();
});

test('наценка по умолчанию равна 100 процентам, пока настройка не задана', function (): void {
    $settings = app(ApplicationSettings::class);

    expect($settings->defaultMarkupPercent())->toBe(100);

    $settings->storeDefaultMarkupPercent(180);

    expect($settings->defaultMarkupPercent())->toBe(180)
        ->and(Setting::query()->where('key', Setting::DEFAULT_MARKUP_PERCENT)->count())->toBe(1);

    $settings->storeDefaultMarkupPercent(120);

    expect($settings->defaultMarkupPercent())->toBe(120)
        ->and(Setting::query()->count())->toBe(1);
});

test('наценка модели переопределяет наценку по умолчанию', function (): void {
    $withOwnMarkup = ChatModel::factory()->make(['markup_percent' => 50]);
    $withoutOwnMarkup = ChatModel::factory()->make(['markup_percent' => null]);

    expect($withOwnMarkup->markupPercent(100))->toBe(50)
        ->and($withoutOwnMarkup->markupPercent(100))->toBe(100);
});

test('консольная команда синхронизации запускается по расписанию и вручную', function (): void {
    fakeProviderCatalog([catalogItem('deepseek/deepseek-v4-flash-0731')]);

    $this->artisan('chat-models:sync')
        ->assertSuccessful();

    expect(ChatModel::query()->count())->toBe(1);
});

test('команда сообщает о недоступности провайдера ошибкой', function (): void {
    Http::fake(['provider.test/*' => Http::failedConnection()]);

    $this->artisan('chat-models:sync')->assertFailed();
});

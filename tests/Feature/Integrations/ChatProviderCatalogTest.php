<?php

declare(strict_types=1);

use App\Data\Provider\ChatModelDescriptionData;
use App\Integrations\Contracts\ChatProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Config::set('openrouter.key', 'test-key');
    Config::set('openrouter.base_url', 'https://provider.test/api/v1');
    Config::set('openrouter.proxy', 'http://proxy.test:4888');
    Config::set('billing.usd_rate_kopecks', 10000);

    Http::preventStrayRequests();
});

/**
 * Элемент каталога провайдера: текстовая модель с ценами в долларах за токен.
 *
 * @return array<string, mixed>
 */
function providerModel(string $id, string $promptPrice, string $completionPrice): array
{
    return [
        'id' => $id,
        'name' => 'Название '.$id,
        'description' => 'Описание '.$id,
        'context_length' => 163840,
        'architecture' => [
            'input_modalities' => ['text'],
            'output_modalities' => ['text'],
            'modality' => 'text->text',
        ],
        'pricing' => [
            'prompt' => $promptPrice,
            'completion' => $completionPrice,
        ],
    ];
}

/**
 * @param  array<int, array<string, mixed>>  $models
 */
function fakeCatalog(array $models): void
{
    Http::fake([
        'provider.test/api/v1/models' => Http::response(['data' => $models]),
    ]);
}

test('описания приходят только по кодам перечня, а цены переводятся в тысячные доли копейки', function (): void {
    fakeCatalog([
        providerModel('deepseek/deepseek-v4-flash-0731', '0.00000002', '0.00000008'),
        providerModel('anthropic/claude-opus-5', '0.000015', '0.000075'),
        providerModel('чужая/модель', '0.000001', '0.000002'),
    ]);

    $catalog = app(ChatProvider::class)->chatModelDescriptions([
        'deepseek/deepseek-v4-flash-0731',
        'anthropic/claude-opus-5',
    ]);

    expect($catalog->isAvailable)->toBeTrue()
        ->and($catalog->descriptions)->toHaveCount(2)
        ->and($catalog->missingModelCodes)->toBeEmpty();

    $cheapest = $catalog->descriptions[0];
    $expensive = $catalog->descriptions[1];

    expect($cheapest->modelCode)->toBe('deepseek/deepseek-v4-flash-0731')
        ->and($cheapest->inputPricePerMillionTokens)->toBe(200_000)
        ->and($cheapest->outputPricePerMillionTokens)->toBe(800_000)
        ->and($cheapest->contextLength)->toBe(163840)
        ->and($cheapest->isDeprecated)->toBeFalse()
        ->and($expensive->inputPricePerMillionTokens)->toBe(150_000_000)
        ->and($expensive->outputPricePerMillionTokens)->toBe(750_000_000);
});

test('цена в экспоненциальной записи переводится без потери точности', function (): void {
    fakeCatalog([providerModel('deepseek/deepseek-v4-flash-0731', '2e-8', '8e-8')]);

    $catalog = app(ChatProvider::class)->chatModelDescriptions(['deepseek/deepseek-v4-flash-0731']);

    expect($catalog->descriptions[0]->inputPricePerMillionTokens)->toBe(200_000)
        ->and($catalog->descriptions[0]->outputPricePerMillionTokens)->toBe(800_000);
});

test('код перечня, которого нет у провайдера, возвращается отдельным списком', function (): void {
    fakeCatalog([providerModel('anthropic/claude-opus-5', '0.000015', '0.000075')]);

    $catalog = app(ChatProvider::class)->chatModelDescriptions([
        'anthropic/claude-opus-5',
        'openai/gpt-5.6-luna',
    ]);

    expect($catalog->isAvailable)->toBeTrue()
        ->and($catalog->descriptions)->toHaveCount(1)
        ->and($catalog->missingModelCodes)->toBe(['openai/gpt-5.6-luna']);
});

test('модель без текстового ответа и модель без пригодной цены в каталог не попадают', function (): void {
    $withoutText = providerModel('openai/gpt-5.6-luna', '0.000001', '0.000002');
    $withoutText['architecture']['output_modalities'] = ['image'];

    $withoutPrice = providerModel('x-ai/grok-4.6', '-1', '-1');

    fakeCatalog([$withoutText, $withoutPrice]);

    $catalog = app(ChatProvider::class)->chatModelDescriptions([
        'openai/gpt-5.6-luna',
        'x-ai/grok-4.6',
    ]);

    expect($catalog->descriptions)->toBeEmpty()
        ->and($catalog->missingModelCodes)->toBe(['openai/gpt-5.6-luna', 'x-ai/grok-4.6']);
});

test('устаревшая у провайдера модель приходит с признаком устаревшей', function (): void {
    $deprecated = providerModel('qwen/qwen3.8-flash', '0.0000001', '0.0000004');
    $deprecated['deprecated'] = '2026-12-01';

    fakeCatalog([$deprecated]);

    $catalog = app(ChatProvider::class)->chatModelDescriptions(['qwen/qwen3.8-flash']);

    expect($catalog->descriptions[0])->toBeInstanceOf(ChatModelDescriptionData::class)
        ->and($catalog->descriptions[0]->isDeprecated)->toBeTrue();
});

test('недоступность провайдера возвращает каталог без данных, а не исключение', function (): void {
    Http::fake(['provider.test/*' => Http::failedConnection()]);

    $catalog = app(ChatProvider::class)->chatModelDescriptions(['anthropic/claude-opus-5']);

    expect($catalog->isAvailable)->toBeFalse()
        ->and($catalog->descriptions)->toBeEmpty()
        ->and($catalog->missingModelCodes)->toBeEmpty();
});

test('ошибка провайдера возвращает каталог без данных', function (): void {
    Http::fake(['provider.test/*' => Http::response(['error' => 'unauthorized'], 401)]);

    $catalog = app(ChatProvider::class)->chatModelDescriptions(['anthropic/claude-opus-5']);

    expect($catalog->isAvailable)->toBeFalse();
});

test('без заданного прокси запрос к провайдеру не уходит', function (): void {
    Config::set('openrouter.proxy', '');
    Http::fake();

    $catalog = app(ChatProvider::class)->chatModelDescriptions(['anthropic/claude-opus-5']);

    expect($catalog->isAvailable)->toBeFalse();

    Http::assertNothingSent();
});

test('запрос каталога уходит через прокси с ключом провайдера', function (): void {
    fakeCatalog([]);

    app(ChatProvider::class)->chatModelDescriptions(['anthropic/claude-opus-5']);

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://provider.test/api/v1/models'
            && $request->hasHeader('Authorization', 'Bearer test-key');
    });
});

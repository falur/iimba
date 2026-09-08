<?php

declare(strict_types=1);

use App\Data\Provider\ChatCompletionChunkData;
use App\Data\Provider\ChatCompletionMessageData;
use App\Data\Provider\ChatCompletionRequestData;
use App\Enums\ChatCompletionFailureReason;
use App\Enums\ChatMessageRole;
use App\Enums\ChatMessageStatus;
use App\Integrations\Contracts\ChatProvider;
use Illuminate\Http\Client\ConnectionException;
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
 * Тело потокового ответа провайдера из готовых строк событий.
 *
 * @param  array<int, string>  $events
 */
function streamBody(array $events): string
{
    return implode('', array_map(static fn (string $event): string => $event."\n\n", $events));
}

/**
 * Событие с очередным текстовым фрагментом.
 */
function textEvent(string $text): string
{
    return 'data: '.json_encode([
        'id' => 'gen-1',
        'choices' => [['delta' => ['content' => $text]]],
    ], JSON_THROW_ON_ERROR);
}

/**
 * Последнее событие со статистикой запроса: расход токенов и себестоимость
 * в кредитах аккаунта провайдера.
 */
function usageEvent(int $promptTokens, int $completionTokens, ?float $cost = 0.0123): string
{
    $usage = ['prompt_tokens' => $promptTokens, 'completion_tokens' => $completionTokens];

    if ($cost !== null) {
        $usage['cost'] = $cost;
    }

    return 'data: '.json_encode([
        'id' => 'gen-1',
        'choices' => [['delta' => []]],
        'usage' => $usage,
    ], JSON_THROW_ON_ERROR);
}

function fakeStream(string $body): void
{
    Http::fake([
        'provider.test/api/v1/chat/completions' => Http::response($body, 200, [
            'Content-Type' => 'text/event-stream',
        ]),
    ]);
}

function completionRequest(): ChatCompletionRequestData
{
    return new ChatCompletionRequestData(
        modelCode: 'anthropic/claude-opus-5',
        messages: [new ChatCompletionMessageData(ChatMessageRole::User, 'Привет')],
    );
}

test('поток отдаёт фрагменты по мере поступления и приносит статистику запроса', function (): void {
    fakeStream(streamBody([
        ': OPENROUTER PROCESSING',
        textEvent('Привет'),
        textEvent(', мир'),
        usageEvent(12, 34),
        'data: [DONE]',
    ]));

    $received = [];

    $result = app(ChatProvider::class)->streamChatCompletion(
        completionRequest(),
        function (ChatCompletionChunkData $chunk) use (&$received): bool {
            $received[] = $chunk->text;

            return true;
        },
    );

    expect($received)->toBe(['Привет', ', мир'])
        ->and($result->status)->toBe(ChatMessageStatus::Completed)
        ->and($result->content)->toBe('Привет, мир')
        ->and($result->promptTokens)->toBe(12)
        ->and($result->completionTokens)->toBe(34)
        ->and($result->providerCostThousandths)->toBe(123_000)
        ->and($result->providerGenerationId)->toBe('gen-1')
        ->and($result->failureReason)->toBeNull();
});

test('себестоимость приходит в тысячных долях копейки по курсу доллара', function (): void {
    fakeStream(streamBody([
        textEvent('Ответ'),
        usageEvent(promptTokens: 12, completionTokens: 34, cost: 0.0000001234),
        'data: [DONE]',
    ]));

    $result = app(ChatProvider::class)->streamChatCompletion(
        completionRequest(),
        fn (ChatCompletionChunkData $chunk): bool => true,
    );

    // 0,0000001234 доллара по курсу 100 ₽ — 0,001234 копейки, а доли копейки
    // округляются вверх: расхождение всегда в нашу пользу.
    expect($result->providerCostThousandths)->toBe(2);
});

test('ответ без себестоимости оставляет её неизвестной', function (): void {
    fakeStream(streamBody([
        textEvent('Ответ'),
        usageEvent(promptTokens: 12, completionTokens: 34, cost: null),
        'data: [DONE]',
    ]));

    $result = app(ChatProvider::class)->streamChatCompletion(
        completionRequest(),
        fn (ChatCompletionChunkData $chunk): bool => true,
    );

    expect($result->promptTokens)->toBe(12)
        ->and($result->providerCostThousandths)->toBeNull();
});

test('отказ обработчика останавливает генерацию и сохраняет пришедшую часть', function (): void {
    fakeStream(streamBody([
        textEvent('Первый'),
        textEvent(' второй'),
        usageEvent(5, 7),
        'data: [DONE]',
    ]));

    $received = [];

    $result = app(ChatProvider::class)->streamChatCompletion(
        completionRequest(),
        function (ChatCompletionChunkData $chunk) use (&$received): bool {
            $received[] = $chunk->text;

            return false;
        },
    );

    expect($received)->toBe(['Первый'])
        ->and($result->status)->toBe(ChatMessageStatus::Stopped)
        ->and($result->content)->toBe('Первый')
        ->and($result->failureReason)->toBeNull();
});

test('ошибка в середине потока завершает ответ сбоем с уже полученным текстом', function (): void {
    fakeStream(streamBody([
        textEvent('Начало ответа'),
        'data: '.json_encode(['error' => ['code' => 502, 'message' => 'upstream error']], JSON_THROW_ON_ERROR),
    ]));

    $result = app(ChatProvider::class)->streamChatCompletion(
        completionRequest(),
        fn (ChatCompletionChunkData $chunk): bool => true,
    );

    expect($result->status)->toBe(ChatMessageStatus::Failed)
        ->and($result->failureReason)->toBe(ChatCompletionFailureReason::StreamError)
        ->and($result->content)->toBe('Начало ответа')
        ->and($result->promptTokens)->toBeNull();
});

test('ошибка провайдера до начала потока не даёт ни текста, ни токенов', function (): void {
    Http::fake([
        'provider.test/*' => Http::response(['error' => ['message' => 'rate limited']], 429),
    ]);

    $result = app(ChatProvider::class)->streamChatCompletion(
        completionRequest(),
        fn (ChatCompletionChunkData $chunk): bool => true,
    );

    expect($result->status)->toBe(ChatMessageStatus::Failed)
        ->and($result->failureReason)->toBe(ChatCompletionFailureReason::ProviderError)
        ->and($result->content)->toBe('');
});

test('истёкший срок ожидания приходит причиной таймаута', function (): void {
    Http::fake([
        'provider.test/*' => fn (): never => throw new ConnectionException('cURL error 28: Operation timed out'),
    ]);

    $result = app(ChatProvider::class)->streamChatCompletion(
        completionRequest(),
        fn (ChatCompletionChunkData $chunk): bool => true,
    );

    expect($result->status)->toBe(ChatMessageStatus::Failed)
        ->and($result->failureReason)->toBe(ChatCompletionFailureReason::Timeout);
});

test('неустановленное соединение приходит причиной недоступности прокси', function (): void {
    Http::fake([
        'provider.test/*' => fn (): never => throw new ConnectionException('cURL error 7: Failed to connect to proxy'),
    ]);

    $result = app(ChatProvider::class)->streamChatCompletion(
        completionRequest(),
        fn (ChatCompletionChunkData $chunk): bool => true,
    );

    expect($result->status)->toBe(ChatMessageStatus::Failed)
        ->and($result->failureReason)->toBe(ChatCompletionFailureReason::ProxyUnavailable);
});

test('без заданного прокси запрос дополнения не уходит', function (): void {
    Config::set('openrouter.proxy', '');
    Http::fake();

    $result = app(ChatProvider::class)->streamChatCompletion(
        completionRequest(),
        fn (ChatCompletionChunkData $chunk): bool => true,
    );

    expect($result->failureReason)->toBe(ChatCompletionFailureReason::ProxyUnavailable);

    Http::assertNothingSent();
});

test('в локальной разработке запрос дополнения уходит и без прокси', function (): void {
    app()->detectEnvironment(fn (): string => 'local');
    Config::set('openrouter.proxy', '');
    fakeStream(streamBody([
        textEvent('Ответ'),
        usageEvent(promptTokens: 12, completionTokens: 34),
        'data: [DONE]',
    ]));

    $result = app(ChatProvider::class)->streamChatCompletion(
        completionRequest(),
        fn (ChatCompletionChunkData $chunk): bool => true,
    );

    expect($result->status)->toBe(ChatMessageStatus::Completed)
        ->and($result->failureReason)->toBeNull();
});

test('в запрос уходят только модель, роли и текст сообщений', function (): void {
    fakeStream(streamBody([textEvent('Ответ'), 'data: [DONE]']));

    app(ChatProvider::class)->streamChatCompletion(
        new ChatCompletionRequestData(
            modelCode: 'anthropic/claude-opus-5',
            messages: [
                new ChatCompletionMessageData(ChatMessageRole::User, 'Первый вопрос'),
                new ChatCompletionMessageData(ChatMessageRole::Assistant, 'Первый ответ'),
                new ChatCompletionMessageData(ChatMessageRole::User, 'Второй вопрос'),
            ],
        ),
        fn (ChatCompletionChunkData $chunk): bool => true,
    );

    Http::assertSent(function (Request $request): bool {
        $body = $request->data();

        return $request->url() === 'https://provider.test/api/v1/chat/completions'
            && $body['model'] === 'anthropic/claude-opus-5'
            && $body['stream'] === true
            && $body['usage'] === ['include' => true]
            && $body['messages'] === [
                ['role' => 'user', 'content' => 'Первый вопрос'],
                ['role' => 'assistant', 'content' => 'Первый ответ'],
                ['role' => 'user', 'content' => 'Второй вопрос'],
            ]
            && array_keys($body) === ['model', 'messages', 'stream', 'usage'];
    });
});

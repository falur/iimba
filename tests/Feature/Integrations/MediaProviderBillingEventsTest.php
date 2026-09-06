<?php

declare(strict_types=1);

use App\Data\Provider\MediaBillingEventsData;
use App\Enums\MediaFailureReason;
use App\Integrations\Contracts\MediaProvider;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Config::set('fal.key', 'test-key');
    Config::set('fal.admin_key', 'test-admin-key');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('fal.billing_events_page_size', 5000);
    Config::set('billing.usd_rate_kopecks', 10000);

    // Пауза перед повтором после ограничения частоты подменяется:
    // тест проверяет сам повтор, а не время ожидания.
    Sleep::fake();

    Http::preventStrayRequests();
});

/**
 * Начало периода, за который запрашивается счёт.
 */
function billingPeriodStart(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-09-01 00:00:00');
}

/**
 * Конец периода, за который запрашивается счёт.
 */
function billingPeriodEnd(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-09-02 00:00:00');
}

/**
 * Счёт провайдера за период.
 */
function providerBillingEvents(): MediaBillingEventsData
{
    return app(MediaProvider::class)->billingEvents(start: billingPeriodStart(), end: billingPeriodEnd());
}

/**
 * Страница ответа со счётом.
 *
 * @param  array<int, array<string, mixed>>  $events
 * @return array<string, mixed>
 */
function billingEventsPage(array $events, ?string $nextCursor = null): array
{
    return [
        'billing_events' => $events,
        'next_cursor' => $nextCursor,
        'has_more' => $nextCursor !== null,
    ];
}

test('стоимость каждого запроса приводится к внутренней единице', function (): void {
    Http::fake([
        'fal.test/v1/models/billing-events*' => Http::response(billingEventsPage([
            ['request_id' => 'req-1', 'cost_estimate_nano_usd' => 80_000_000],
            ['request_id' => 'req-2', 'cost_estimate_nano_usd' => 1],
        ])),
    ]);

    $billing = providerBillingEvents();

    expect($billing->isAvailable)->toBeTrue()
        ->and($billing->failureReason)->toBeNull()
        ->and($billing->events)->toHaveCount(2)
        ->and($billing->events[0]->requestId)->toBe('req-1')
        ->and($billing->events[0]->costThousandths)->toBe(800_000)
        ->and($billing->events[1]->requestId)->toBe('req-2')
        ->and($billing->events[1]->costThousandths)->toBe(1);
});

test('страницы счёта дочитываются по курсору', function (): void {
    Http::fakeSequence()
        ->push(billingEventsPage(
            events: [['request_id' => 'req-1', 'cost_estimate_nano_usd' => 80_000_000]],
            nextCursor: 'next-page',
        ))
        ->push(billingEventsPage([['request_id' => 'req-2', 'cost_estimate_nano_usd' => 40_000_000]]));

    $billing = providerBillingEvents();

    expect($billing->isAvailable)->toBeTrue()
        ->and($billing->events)->toHaveCount(2)
        ->and($billing->events[1]->requestId)->toBe('req-2');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'cursor=next-page'));
});

test('наружу уходит только период и ключ платформенного API', function (): void {
    Http::fake([
        'fal.test/v1/models/billing-events*' => Http::response(billingEventsPage([])),
    ]);

    expect(providerBillingEvents()->isAvailable)->toBeTrue();

    Http::assertSent(function (Request $request): bool {
        $query = [];
        parse_str(string: (string) parse_url(url: $request->url(), component: PHP_URL_QUERY), result: $query);

        return array_keys($query) === ['start', 'end', 'limit']
            && $query['start'] === billingPeriodStart()->toIso8601String()
            && $query['end'] === billingPeriodEnd()->toIso8601String()
            && $query['limit'] === '5000'
            && $request->header('Authorization') === ['Key test-admin-key']
            && $request->body() === '';
    });
});

test('ограничение частоты повторяет ту же страницу после названной паузы', function (): void {
    Http::fakeSequence()
        ->push(status: 429, headers: ['Retry-After' => '21'])
        ->push(billingEventsPage([['request_id' => 'req-1', 'cost_estimate_nano_usd' => 80_000_000]]));

    $billing = providerBillingEvents();

    expect($billing->isAvailable)->toBeTrue()
        ->and($billing->events)->toHaveCount(1);

    Http::assertSentCount(2);
    Sleep::assertSlept(fn (CarbonInterval $duration): bool => $duration->totalSeconds === 21.0);
});

test('исчерпанные попытки после ограничения частоты дают недоступность', function (): void {
    Http::fake([
        'fal.test/v1/models/billing-events*' => Http::response(status: 429, headers: ['Retry-After' => '21']),
    ]);

    $billing = providerBillingEvents();

    expect($billing->isAvailable)->toBeFalse()
        ->and($billing->failureReason)->toBe(MediaFailureReason::ProviderError)
        ->and($billing->events)->toBeEmpty();

    Http::assertSentCount(3);
});

test('отказ обмена возвращается причиной без исключения', function (Closure $arrange, MediaFailureReason $reason): void {
    $arrange();

    $billing = providerBillingEvents();

    expect($billing->isAvailable)->toBeFalse()
        ->and($billing->failureReason)->toBe($reason)
        ->and($billing->events)->toBeEmpty();
})->with([
    'прокси не задан' => [
        function (): void {
            Config::set('fal.proxy', '');
        },
        MediaFailureReason::ProxyUnavailable,
    ],
    'ключ платформенного API не задан' => [
        function (): void {
            Config::set('fal.admin_key', '');
        },
        MediaFailureReason::ProviderError,
    ],
    'ошибка транспорта' => [
        function (): void {
            Http::fake(fn (): never => throw new ConnectionException('Could not resolve proxy'));
        },
        MediaFailureReason::ProxyUnavailable,
    ],
    'провайдер ответил ошибкой' => [
        function (): void {
            Http::fake(['fal.test/v1/models/billing-events*' => Http::response(['detail' => 'forbidden'], 403)]);
        },
        MediaFailureReason::ProviderError,
    ],
]);

test('без прокси и без ключа платформенного API запрос не уходит вовсе', function (string $setting): void {
    Config::set($setting, '');

    expect(providerBillingEvents()->isAvailable)->toBeFalse();

    Http::assertNothingSent();
})->with([
    'прокси' => 'fal.proxy',
    'ключ платформенного API' => 'fal.admin_key',
]);

test('пустой счёт за период отказом не является', function (): void {
    Http::fake([
        'fal.test/v1/models/billing-events*' => Http::response(billingEventsPage([])),
    ]);

    $billing = providerBillingEvents();

    expect($billing->isAvailable)->toBeTrue()
        ->and($billing->failureReason)->toBeNull()
        ->and($billing->events)->toBeEmpty();
});

test('событие без идентификатора запроса или без суммы отбрасывается', function (): void {
    Http::fake([
        'fal.test/v1/models/billing-events*' => Http::response(billingEventsPage([
            ['request_id' => 'req-1', 'cost_estimate_nano_usd' => 80_000_000],
            ['cost_estimate_nano_usd' => 80_000_000],
            ['request_id' => 'req-3'],
            ['request_id' => 'req-4', 'cost_estimate_nano_usd' => '80000000'],
        ])),
    ]);

    $billing = providerBillingEvents();

    expect($billing->events)->toHaveCount(1)
        ->and($billing->events[0]->requestId)->toBe('req-1');
});

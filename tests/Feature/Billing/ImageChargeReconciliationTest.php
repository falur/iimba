<?php

declare(strict_types=1);

use App\Actions\Billing\ReconcileImageCharges;
use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationType;
use App\Enums\ImageGenerationStatus;
use App\Livewire\App\Transactions;
use App\Models\BalanceOperation;
use App\Models\ImageGeneration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    Config::set('fal.admin_key', 'test-admin-key');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('billing.usd_rate_kopecks', 10000);
    Config::set('billing.image_hold_lifetime_minutes', 120);
    Config::set('billing.reconcile_lag_hours', 24);
    Config::set('billing.reconcile_max_age_days', 7);
    Config::set('billing.reconcile_threshold_kopecks', 100);

    Http::preventStrayRequests();
});

/**
 * Событие счёта провайдера за один запрос.
 *
 * @return array<string, mixed>
 */
function billingEvent(string $requestId, int $nanoUsd): array
{
    return ['request_id' => $requestId, 'cost_estimate_nano_usd' => $nanoUsd];
}

/**
 * Счёт провайдера одной страницей.
 *
 * @param  array<int, array<string, mixed>>  $events
 */
function fakeBillingEvents(array $events): void
{
    Http::fake([
        'fal.test/v1/models/billing-events*' => Http::response([
            'billing_events' => $events,
            'next_cursor' => null,
            'has_more' => false,
        ]),
    ]);
}

/**
 * Завершённая генерация в окне сверки: провайдер выдал идентификатор запроса,
 * списание сделано по цене каталога, сверки ещё не было.
 */
function reconcilableGeneration(
    string $requestId = 'req-1',
    ?int $chargedAmount = 800,
    int $markupPercent = 100,
    ?CarbonImmutable $finishedAt = null,
    int $balance = 100_000,
): ImageGeneration {
    return ImageGeneration::factory()
        ->for(User::factory()->create(['balance' => $balance]))
        ->succeeded()
        ->create([
            'provider_request_id' => $requestId,
            'markup_percent' => $markupPercent,
            'charged_amount' => $chargedAmount,
            'finished_at' => $finishedAt ?? now()->subDays(2),
        ]);
}

/**
 * Уточнение, проведённое по этой генерации.
 */
function reconciliationOf(ImageGeneration $generation): ?BalanceOperation
{
    $operation = $generation->balanceOperations()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Reconciliation)
        ->first();

    return $operation instanceof BalanceOperation ? $operation : null;
}

test('недостача дописывается, переплата возвращается', function (int $nanoUsd, int $providerActualCost, BalanceOperationDirection $direction, int $amount, int $balance): void {
    fakeBillingEvents([billingEvent(requestId: 'req-1', nanoUsd: $nanoUsd)]);

    $generation = reconcilableGeneration();

    $result = app(ReconcileImageCharges::class)->handle();

    $generation->refresh();
    $reconciliation = reconciliationOf($generation);

    expect($result->isProviderAvailable)->toBeTrue()
        ->and($result->reconciledCount)->toBe(1)
        ->and($result->differenceCount)->toBe(1)
        ->and($result->refinedCount)->toBe(1)
        ->and($generation->provider_actual_cost)->toBe($providerActualCost)
        ->and($generation->reconciled_at)->not->toBeNull()
        ->and($reconciliation?->direction)->toBe($direction)
        ->and($reconciliation?->amount)->toBe($amount)
        ->and($reconciliation?->provider_cost)->toBe($providerActualCost)
        ->and($reconciliation?->author_id)->toBeNull()
        ->and($reconciliation?->reason)->toBeNull()
        ->and($reconciliation?->idempotency_key)->toBe('image-generation:'.$generation->id.':reconcile')
        ->and($generation->user->refresh()->balance)->toBe($balance);
})->with([
    'факт выше нашего списания' => [80_000_000, 800, BalanceOperationDirection::Minus, 800, 100_000 - 800],
    'факт ниже нашего списания' => [20_000_000, 200, BalanceOperationDirection::Plus, 400, 100_000 + 400],
]);

test('расхождение меньше порога оставляет отметку и факт без денежной операции', function (): void {
    fakeBillingEvents([billingEvent(requestId: 'req-1', nanoUsd: 42_000_000)]);

    $generation = reconcilableGeneration();

    $result = app(ReconcileImageCharges::class)->handle();

    $generation->refresh();

    expect($result->reconciledCount)->toBe(1)
        ->and($result->differenceCount)->toBe(1)
        ->and($result->refinedCount)->toBe(0)
        ->and($result->differenceAmount)->toBe(40)
        ->and($generation->provider_actual_cost)->toBe(420)
        ->and($generation->reconciled_at)->not->toBeNull()
        ->and(reconciliationOf($generation))->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(100_000);
});

test('стоимость нескольких событий одного запроса складывается', function (): void {
    fakeBillingEvents([
        billingEvent(requestId: 'req-1', nanoUsd: 50_000_000),
        billingEvent(requestId: 'req-1', nanoUsd: 30_000_000),
    ]);

    $generation = reconcilableGeneration();

    app(ReconcileImageCharges::class)->handle();

    expect($generation->refresh()->provider_actual_cost)->toBe(800)
        ->and(reconciliationOf($generation)?->amount)->toBe(800);
});

test('событие чужого запроса отбрасывается', function (): void {
    fakeBillingEvents([billingEvent(requestId: 'req-чужой', nanoUsd: 80_000_000)]);

    $generation = reconcilableGeneration();

    $result = app(ReconcileImageCharges::class)->handle();

    $generation->refresh();

    expect($result->reconciledCount)->toBe(0)
        ->and($generation->provider_actual_cost)->toBeNull()
        ->and($generation->reconciled_at)->toBeNull()
        ->and(reconciliationOf($generation))->toBeNull();
});

test('отсутствие события у генерации ничего не меняет', function (): void {
    fakeBillingEvents([]);

    $generation = reconcilableGeneration();

    $result = app(ReconcileImageCharges::class)->handle();

    $generation->refresh();

    expect($result->reconciledCount)->toBe(0)
        ->and($generation->provider_actual_cost)->toBeNull()
        ->and($generation->reconciled_at)->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(100_000);
});

test('отсутствие кандидатов не даёт запроса к провайдеру', function (): void {
    fakeBillingEvents([billingEvent(requestId: 'req-1', nanoUsd: 80_000_000)]);

    $result = app(ReconcileImageCharges::class)->handle();

    expect($result->isProviderAvailable)->toBeTrue()
        ->and($result->reconciledCount)->toBe(0);

    Http::assertNothingSent();
});

test('генерация свежее лага и старше предельного возраста в выборку не попадает', function (CarbonImmutable $finishedAt): void {
    fakeBillingEvents([billingEvent(requestId: 'req-1', nanoUsd: 80_000_000)]);

    $generation = reconcilableGeneration(finishedAt: $finishedAt);

    $result = app(ReconcileImageCharges::class)->handle();

    expect($result->reconciledCount)->toBe(0)
        ->and($generation->refresh()->reconciled_at)->toBeNull();

    Http::assertNothingSent();
})->with([
    'свежее лага' => fn (): CarbonImmutable => now()->subHours(1),
    'старше предельного возраста' => fn (): CarbonImmutable => now()->subDays(8),
]);

test('повторный прогон второй операции не создаёт', function (): void {
    fakeBillingEvents([billingEvent(requestId: 'req-1', nanoUsd: 80_000_000)]);

    $generation = reconcilableGeneration();

    app(ReconcileImageCharges::class)->handle();
    $secondRun = app(ReconcileImageCharges::class)->handle();

    expect($secondRun->reconciledCount)->toBe(0)
        ->and($generation->balanceOperations()->where(column: 'type', operator: '=', value: BalanceOperationType::Reconciliation)->count())->toBe(1)
        ->and($generation->user->refresh()->balance)->toBe(100_000 - 800);
});

test('генерация без списания получает только факт и отметку', function (): void {
    fakeBillingEvents([billingEvent(requestId: 'req-1', nanoUsd: 80_000_000)]);

    $generation = reconcilableGeneration(chargedAmount: null);
    $generation->status = ImageGenerationStatus::Failed;
    $generation->save();

    $result = app(ReconcileImageCharges::class)->handle();

    $generation->refresh();

    expect($result->reconciledCount)->toBe(1)
        ->and($result->differenceCount)->toBe(0)
        ->and($result->refinedCount)->toBe(0)
        ->and($generation->provider_actual_cost)->toBe(800)
        ->and($generation->reconciled_at)->not->toBeNull()
        ->and(reconciliationOf($generation))->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(100_000);
});

test('мягко удалённая пользователем генерация сверяется наравне с остальными', function (): void {
    fakeBillingEvents([billingEvent(requestId: 'req-1', nanoUsd: 80_000_000)]);

    $generation = reconcilableGeneration();
    $generation->delete();

    $result = app(ReconcileImageCharges::class)->handle();

    $generation->refresh();

    expect($result->refinedCount)->toBe(1)
        ->and($generation->trashed())->toBeTrue()
        ->and($generation->reconciled_at)->not->toBeNull()
        ->and(reconciliationOf($generation)?->amount)->toBe(800)
        ->and($generation->user->refresh()->balance)->toBe(100_000 - 800);
});

test('уточнение уводит баланс в минус', function (): void {
    fakeBillingEvents([billingEvent(requestId: 'req-1', nanoUsd: 80_000_000)]);

    $generation = reconcilableGeneration(balance: 100);

    app(ReconcileImageCharges::class)->handle();

    expect($generation->user->refresh()->balance)->toBe(-700);
});

test('недоступность провайдера не помечает сверенным ничего', function (): void {
    Http::fake(['fal.test/v1/models/billing-events*' => Http::response(['detail' => 'forbidden'], 403)]);

    $generation = reconcilableGeneration();

    $result = app(ReconcileImageCharges::class)->handle();

    $generation->refresh();

    expect($result->isProviderAvailable)->toBeFalse()
        ->and($result->reconciledCount)->toBe(0)
        ->and($generation->provider_actual_cost)->toBeNull()
        ->and($generation->reconciled_at)->toBeNull()
        ->and(reconciliationOf($generation))->toBeNull()
        ->and($generation->user->refresh()->balance)->toBe(100_000);
});

test('уточнение видно пользователю в истории операций со ссылкой на генерацию', function (): void {
    fakeBillingEvents([billingEvent(requestId: 'req-1', nanoUsd: 80_000_000)]);

    $generation = reconcilableGeneration();

    app(ReconcileImageCharges::class)->handle();

    $this->actingAs($generation->user);

    Livewire::test(Transactions::class)
        ->assertSeeText('Уточнение')
        ->assertSeeText('−8,00 ₽')
        ->assertSee(route('images.show', ['generation' => $generation->id]));
});

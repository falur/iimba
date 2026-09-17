<?php

declare(strict_types=1);

use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Billing\HoldFunds;
use App\Actions\Billing\ReconcilePendingRefunds;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\RefundStatus;
use App\Models\BalanceOperation;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Config::set('yookassa.shop_id', '123456');
    Config::set('yookassa.secret_key', 'test-secret');
    Config::set('yookassa.api_url', 'https://provider.test/v3');

    Http::preventStrayRequests();
});

/**
 * Возврат в ожидании с действующим удержанием под него.
 */
function reconcilableRefund(string $providerRefundId = 'provider-refund-1'): PaymentRefund
{
    $user = User::factory()->create(['balance' => 500_00]);

    $payment = Payment::factory()->paid()->create([
        'user_id' => $user->getKey(),
        'amount' => 500_00,
        'provider_fee' => 17_50,
        'provider_payment_id' => 'provider-payment-1',
    ]);

    $refund = PaymentRefund::factory()->create([
        'payment_id' => $payment->getKey(),
        'amount' => 100_00,
        'payout_amount' => 96_50,
        'fee_amount' => 3_50,
        'provider_refund_id' => $providerRefundId,
    ]);

    app(HoldFunds::class)->handle(
        user: $user,
        amount: 100_00,
        idempotencyKey: $refund->idempotency_key.':hold',
        subject: $refund,
    );

    return $refund;
}

test('досверка доводит исполненный возврат до баланса', function (): void {
    Http::fake([
        'provider.test/v3/refunds/provider-refund-1' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'succeeded',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '96.50', 'currency' => 'RUB'],
        ]),
    ]);

    $refund = reconcilableRefund();

    expect(app(ReconcilePendingRefunds::class)->handle())->toBe(1)
        ->and($refund->refresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->payment->user->refresh()->balance)->toBe(400_00);
});

test('досверка находит отказ, о котором провайдер не уведомляет', function (): void {
    Http::fake([
        'provider.test/v3/refunds/provider-refund-1' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'canceled',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '96.50', 'currency' => 'RUB'],
            'cancellation_details' => ['party' => 'yoo_money', 'reason' => 'insufficient_funds'],
        ]),
    ]);

    $refund = reconcilableRefund();

    app(ReconcilePendingRefunds::class)->handle();

    expect($refund->refresh()->status)->toBe(RefundStatus::Canceled)
        ->and($refund->cancellation_reason)->toBe('insufficient_funds')
        ->and($refund->payment->user->refresh()->availableBalance())->toBe(500_00);
});

test('недоступность провайдера оставляет возврат в ожидании', function (): void {
    Http::fake(['provider.test/v3/refunds/provider-refund-1' => Http::response(['type' => 'error'], 500)]);

    $refund = reconcilableRefund();

    expect(app(ReconcilePendingRefunds::class)->handle())->toBe(0)
        ->and($refund->refresh()->status)->toBe(RefundStatus::Pending)
        ->and($refund->payment->user->refresh()->availableBalance())->toBe(400_00);
});

test('досверка не трогает возврат, не дошедший до провайдера', function (): void {
    $user = User::factory()->create(['balance' => 500_00]);
    $payment = Payment::factory()->paid()->create(['user_id' => $user->getKey()]);
    $refund = PaymentRefund::factory()->unsent()->create(['payment_id' => $payment->getKey()]);

    expect(app(ReconcilePendingRefunds::class)->handle())->toBe(0)
        ->and($refund->refresh()->status)->toBe(RefundStatus::Pending);
});

test('досверка не трогает возврат, вышедший из ожидания', function (): void {
    $user = User::factory()->create(['balance' => 500_00]);
    $payment = Payment::factory()->paid()->create(['user_id' => $user->getKey()]);
    PaymentRefund::factory()->succeeded()->create(['payment_id' => $payment->getKey()]);

    expect(app(ReconcilePendingRefunds::class)->handle())->toBe(0);
});

test('закрытие просроченных удержаний удержание возврата не трогает', function (): void {
    $refund = reconcilableRefund();

    $this->travel(3)->days();

    expect(app(CloseExpiredHolds::class)->handle())->toBe(0);

    $hold = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->firstOrFail();

    expect($hold->status)->toBe(BalanceOperationStatus::Active)
        ->and($refund->payment->user->refresh()->availableBalance())->toBe(400_00);
});

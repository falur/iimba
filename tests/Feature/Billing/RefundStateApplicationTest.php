<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyRefundState;
use App\Actions\Billing\HoldFunds;
use App\Data\Billing\RefundStateData;
use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\RefundStatus;
use App\Models\BalanceOperation;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Возврат в ожидании с действующим удержанием под него: ровно то состояние,
 * в котором его оставляет запуск, принятый провайдером.
 */
function pendingRefund(int $balance = 500_00, int $amount = 100_00, int $payout = 96_50, int $fee = 3_50): PaymentRefund
{
    $user = User::factory()->create(['balance' => $balance]);

    $payment = Payment::factory()->paid()->create([
        'user_id' => $user->getKey(),
        'amount' => 500_00,
        'provider_fee' => 17_50,
    ]);

    $refund = PaymentRefund::factory()->create([
        'payment_id' => $payment->getKey(),
        'amount' => $amount,
        'payout_amount' => $payout,
        'fee_amount' => $fee,
    ]);

    app(HoldFunds::class)->handle(
        user: $user,
        amount: $amount,
        idempotencyKey: $refund->idempotency_key.':hold',
        subject: $refund,
    );

    return $refund;
}

test('подтверждение закрывает удержание и списывает выплату и комиссию', function (): void {
    $refund = pendingRefund();

    $applied = app(ApplyRefundState::class)->handle(
        refundId: $refund->id,
        state: RefundStateData::succeeded(providerPaymentId: 'provider-payment-1', amount: 96_50),
    );

    $user = $refund->payment->user->refresh();

    expect($applied?->status)->toBe(RefundStatus::Succeeded)
        ->and($applied?->succeeded_at)->not->toBeNull()
        ->and($user->balance)->toBe(400_00)
        ->and($user->availableBalance())->toBe(400_00);

    $payout = BalanceOperation::query()
        ->where(column: 'idempotency_key', operator: '=', value: $refund->idempotency_key.':payout')
        ->firstOrFail();
    $fee = BalanceOperation::query()
        ->where(column: 'idempotency_key', operator: '=', value: $refund->idempotency_key.':fee')
        ->firstOrFail();

    expect($payout->type)->toBe(BalanceOperationType::Refund)
        ->and($payout->direction)->toBe(BalanceOperationDirection::Minus)
        ->and($payout->status)->toBe(BalanceOperationStatus::Closed)
        ->and($payout->amount)->toBe(96_50)
        ->and($payout->subject_type)->toBe($refund->getMorphClass())
        ->and($payout->subject_id)->toBe($refund->id)
        ->and($fee->type)->toBe(BalanceOperationType::RefundFee)
        ->and($fee->direction)->toBe(BalanceOperationDirection::Minus)
        ->and($fee->amount)->toBe(3_50);

    $hold = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->firstOrFail();

    expect($hold->status)->toBe(BalanceOperationStatus::Closed);
});

test('отказ возвращает удержание, сохраняет причину и баланс не двигает', function (): void {
    $refund = pendingRefund();

    $applied = app(ApplyRefundState::class)->handle(
        refundId: $refund->id,
        state: RefundStateData::canceled(cancellationReason: 'insufficient_funds'),
    );

    $user = $refund->payment->user->refresh();

    expect($applied?->status)->toBe(RefundStatus::Canceled)
        ->and($applied?->cancellation_reason)->toBe('insufficient_funds')
        ->and($user->balance)->toBe(500_00)
        ->and($user->availableBalance())->toBe(500_00)
        ->and(BalanceOperation::query()
            ->where(column: 'type', operator: '=', value: BalanceOperationType::HoldRelease)
            ->count())->toBe(1);
});

test('повторное применение подтверждения второй раз не списывает', function (): void {
    $refund = pendingRefund();
    $state = RefundStateData::succeeded(providerPaymentId: 'provider-payment-1', amount: 96_50);

    app(ApplyRefundState::class)->handle(refundId: $refund->id, state: $state);
    app(ApplyRefundState::class)->handle(refundId: $refund->id, state: $state);

    $user = $refund->payment->user->refresh();

    expect($user->balance)->toBe(400_00)
        ->and(BalanceOperation::query()
            ->whereIn('type', [BalanceOperationType::Refund, BalanceOperationType::RefundFee])
            ->count())->toBe(2);
});

test('возврат, вышедший из ожидания, применение пропускает', function (): void {
    $refund = pendingRefund();

    app(ApplyRefundState::class)->handle(
        refundId: $refund->id,
        state: RefundStateData::canceled(cancellationReason: 'insufficient_funds'),
    );

    $applied = app(ApplyRefundState::class)->handle(
        refundId: $refund->id,
        state: RefundStateData::succeeded(providerPaymentId: 'provider-payment-1', amount: 96_50),
    );

    expect($applied?->status)->toBe(RefundStatus::Canceled)
        ->and($refund->payment->user->refresh()->balance)->toBe(500_00);
});

test('недоступность провайдера оставляет возврат в ожидании', function (): void {
    $refund = pendingRefund();

    $applied = app(ApplyRefundState::class)->handle(
        refundId: $refund->id,
        state: RefundStateData::providerUnavailable(),
    );

    expect($applied?->status)->toBe(RefundStatus::Pending)
        ->and($refund->payment->user->refresh()->availableBalance())->toBe(400_00);
});

test('возврат в ожидании дольше порога остаётся в ожидании и отмечается предупреждением', function (): void {
    Log::spy();

    $refund = pendingRefund();
    $refund->created_at = now()->subHours(3);
    $refund->save();

    $applied = app(ApplyRefundState::class)->handle(
        refundId: $refund->id,
        state: RefundStateData::pending(providerPaymentId: 'provider-payment-1', amount: 96_50),
    );

    expect($applied?->status)->toBe(RefundStatus::Pending)
        ->and($refund->payment->user->refresh()->availableBalance())->toBe(400_00);

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message): bool => $message === 'Возврат висит в ожидании дольше порога.')
        ->once();
});

test('предупреждение о зависшем возврате пишется один раз', function (): void {
    // Досверка приходит каждую минуту и видит тот же возврат в том же
    // состоянии: без отметки о сообщённом зависании одна застрявшая запись
    // писала бы в журнал одно и то же предупреждение бессрочно.
    Log::spy();

    $refund = pendingRefund();
    $refund->created_at = now()->subHours(3);
    $refund->save();

    $state = RefundStateData::pending(providerPaymentId: 'provider-payment-1', amount: 96_50);

    app(ApplyRefundState::class)->handle(refundId: $refund->id, state: $state);
    app(ApplyRefundState::class)->handle(refundId: $refund->id, state: $state);
    app(ApplyRefundState::class)->handle(refundId: $refund->id, state: $state);

    expect($refund->refresh()->status)->toBe(RefundStatus::Pending)
        ->and($refund->long_wait_reported_at)->not->toBeNull();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message): bool => $message === 'Возврат висит в ожидании дольше порога.')
        ->once();
});

test('списание по возврату может увести баланс в минус', function (): void {
    Log::spy();

    $refund = pendingRefund(balance: 50_00, amount: 100_00, payout: 96_50, fee: 3_50);

    app(ApplyRefundState::class)->handle(
        refundId: $refund->id,
        state: RefundStateData::succeeded(providerPaymentId: 'provider-payment-1', amount: 96_50),
    );

    expect($refund->payment->user->refresh()->balance)->toBe(-50_00);

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message): bool => $message === 'Списание по возврату увело баланс в минус.')
        ->once();
});

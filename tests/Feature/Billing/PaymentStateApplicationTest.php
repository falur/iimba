<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyPaymentState;
use App\Data\Billing\PaymentStateData;
use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\PaymentStatus;
use App\Models\BalanceOperation;
use App\Models\Payment;
use App\Models\User;

/**
 * Платёж, ждущий подтверждения оплаты, у аккаунта с пустым балансом.
 */
function pendingPayment(int $amount = 500_00): Payment
{
    $user = User::factory()->create(['balance' => 0]);

    return Payment::factory()->create([
        'user_id' => $user->getKey(),
        'amount' => $amount,
    ]);
}

test('подтверждённая оплата зачисляется на баланс операцией пополнения', function (): void {
    $payment = pendingPayment(500_00);

    $applied = app(ApplyPaymentState::class)->handle(
        paymentId: $payment->id,
        state: PaymentStateData::paid(500_00),
    );

    expect($applied?->status)->toBe(PaymentStatus::Paid)
        ->and($applied?->paid_at)->not->toBeNull()
        ->and($payment->user->refresh()->balance)->toBe(500_00);

    $credit = BalanceOperation::query()
        ->where(column: 'idempotency_key', operator: '=', value: $payment->idempotency_key)
        ->firstOrFail();

    expect($credit->type)->toBe(BalanceOperationType::TopUp)
        ->and($credit->direction)->toBe(BalanceOperationDirection::Plus)
        ->and($credit->status)->toBe(BalanceOperationStatus::Closed)
        ->and($credit->amount)->toBe(500_00)
        ->and($credit->subject_type)->toBe($payment->getMorphClass())
        ->and($credit->subject_id)->toBe($payment->id);
});

test('повторное применение того же состояния баланс не двигает', function (): void {
    $payment = pendingPayment(500_00);

    app(ApplyPaymentState::class)->handle(paymentId: $payment->id, state: PaymentStateData::paid(500_00));
    app(ApplyPaymentState::class)->handle(paymentId: $payment->id, state: PaymentStateData::paid(500_00));

    expect($payment->user->refresh()->balance)->toBe(500_00)
        ->and(BalanceOperation::query()->where(column: 'user_id', operator: '=', value: $payment->user_id)->count())->toBe(1);
});

test('применение к уже оплаченному платежу ничего не меняет', function (): void {
    $user = User::factory()->create(['balance' => 500_00]);
    $payment = Payment::factory()->paid()->create([
        'user_id' => $user->getKey(),
        'amount' => 500_00,
    ]);

    app(ApplyPaymentState::class)->handle(paymentId: $payment->id, state: PaymentStateData::paid(500_00));

    expect($user->refresh()->balance)->toBe(500_00)
        ->and(BalanceOperation::query()->count())->toBe(0)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Paid);
});

test('применение к уже отменённому платежу его не оплачивает', function (): void {
    $user = User::factory()->create(['balance' => 0]);
    $payment = Payment::factory()->canceled('canceled_by_merchant')->create([
        'user_id' => $user->getKey(),
        'amount' => 500_00,
    ]);

    app(ApplyPaymentState::class)->handle(paymentId: $payment->id, state: PaymentStateData::paid(500_00));

    $payment->refresh();

    expect($user->refresh()->balance)->toBe(0)
        ->and($payment->status)->toBe(PaymentStatus::Canceled)
        ->and($payment->cancellation_reason)->toBe('canceled_by_merchant')
        ->and(BalanceOperation::query()->count())->toBe(0);
});

test('разошедшаяся с запрошенной сумма зачисляется по факту оплаты', function (): void {
    $payment = pendingPayment(500_00);

    app(ApplyPaymentState::class)->handle(paymentId: $payment->id, state: PaymentStateData::paid(499_00));

    $payment->refresh();

    expect($payment->amount)->toBe(499_00)
        ->and($payment->user->refresh()->balance)->toBe(499_00);

    $credit = BalanceOperation::query()
        ->where(column: 'idempotency_key', operator: '=', value: $payment->idempotency_key)
        ->firstOrFail();

    expect($credit->amount)->toBe(499_00);
});

test('отмена сохраняет причину и баланс не трогает', function (): void {
    $payment = pendingPayment(500_00);

    app(ApplyPaymentState::class)->handle(
        paymentId: $payment->id,
        state: PaymentStateData::canceled('payment_canceled_by_user'),
    );

    $payment->refresh();

    expect($payment->status)->toBe(PaymentStatus::Canceled)
        ->and($payment->cancellation_reason)->toBe('payment_canceled_by_user')
        ->and($payment->paid_at)->toBeNull()
        ->and($payment->user->refresh()->balance)->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0);
});

test('недоступность провайдера оставляет платёж в ожидании', function (): void {
    $payment = pendingPayment(500_00);

    $applied = app(ApplyPaymentState::class)->handle(
        paymentId: $payment->id,
        state: PaymentStateData::providerUnavailable(),
    );

    expect($applied?->status)->toBe(PaymentStatus::Pending)
        ->and($payment->user->refresh()->balance)->toBe(0);
});

test('платёж старше предельного срока закрывается отменой по сроку', function (): void {
    config(['billing.payment_lifetime_minutes' => 60]);

    $payment = pendingPayment(500_00);
    $payment->created_at = now()->subMinutes(61);
    $payment->save();

    $applied = app(ApplyPaymentState::class)->handle(
        paymentId: $payment->id,
        state: PaymentStateData::pending(),
    );

    expect($applied?->status)->toBe(PaymentStatus::Canceled)
        ->and($applied?->cancellation_reason)->toBe(Payment::EXPIRED_CANCELLATION_REASON)
        ->and($payment->user->refresh()->balance)->toBe(0);
});

test('платёж моложе предельного срока остаётся в ожидании', function (): void {
    config(['billing.payment_lifetime_minutes' => 60]);

    $payment = pendingPayment(500_00);

    $applied = app(ApplyPaymentState::class)->handle(
        paymentId: $payment->id,
        state: PaymentStateData::pending(),
    );

    expect($applied?->status)->toBe(PaymentStatus::Pending)
        ->and($applied?->cancellation_reason)->toBeNull();
});

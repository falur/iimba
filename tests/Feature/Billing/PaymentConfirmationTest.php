<?php

declare(strict_types=1);

use App\Actions\Billing\ReconcilePendingPayments;
use App\Enums\BalanceOperationType;
use App\Enums\PaymentStatus;
use App\Livewire\App\Transactions;
use App\Models\BalanceOperation;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/** Адрес из опубликованного перечня сетей провайдера. */
const PROVIDER_NETWORK_ADDRESS = '185.71.76.1';

beforeEach(function (): void {
    Config::set('yookassa.shop_id', '123456');
    Config::set('yookassa.secret_key', 'test-secret');
    Config::set('yookassa.api_url', 'https://provider.test/v3');
    Config::set('billing.payment_confirmation_wait_minutes', 2);
    Config::set('billing.payment_lifetime_minutes', 60);

    Http::preventStrayRequests();
});

/**
 * Платёж, ждущий подтверждения оплаты, у аккаунта с пустым балансом.
 */
function paymentAwaitingConfirmation(int $amount = 500_00): Payment
{
    $user = User::factory()->create(['balance' => 0]);

    return Payment::factory()->create([
        'user_id' => $user->getKey(),
        'amount' => $amount,
        'provider_payment_id' => 'provider-payment-1',
    ]);
}

/**
 * Провайдер отвечает подтверждённой оплатой.
 */
function fakePaidState(string $value = '500.00'): void
{
    Http::fake([
        'provider.test/v3/payments/*' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'succeeded',
            'amount' => ['value' => $value, 'currency' => 'RUB'],
        ]),
    ]);
}

/**
 * Уведомление провайдера о платеже с адреса его сети.
 */
function sendNotification(string $providerPaymentId = 'provider-payment-1', string $source = PROVIDER_NETWORK_ADDRESS): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $source])->postJson(
        route('payments.yookassa.notification'),
        ['type' => 'notification', 'event' => 'payment.succeeded', 'object' => ['id' => $providerPaymentId]],
    );
}

test('возврат с оплаты зачисляет баланс и показывает итог', function (): void {
    fakePaidState();

    $payment = paymentAwaitingConfirmation();
    $this->actingAs($payment->user);

    Livewire::test(Transactions::class, ['payment' => $payment->id])
        ->assertDispatched('ts-ui:toast');

    expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and($payment->user->refresh()->balance)->toBe(500_00);
});

test('чужой платёж в адресе возврата ничего не применяет', function (): void {
    Http::fake();

    $payment = paymentAwaitingConfirmation();
    $stranger = User::factory()->create(['balance' => 0]);
    $this->actingAs($stranger);

    Livewire::test(Transactions::class, ['payment' => $payment->id])
        ->assertNotDispatched('ts-ui:toast');

    expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
        ->and($payment->user->refresh()->balance)->toBe(0)
        ->and($stranger->refresh()->balance)->toBe(0);

    Http::assertNothingSent();
});

test('уведомление из сети провайдера зачисляет баланс один раз', function (): void {
    fakePaidState();

    $payment = paymentAwaitingConfirmation();

    sendNotification()->assertNoContent();
    sendNotification()->assertNoContent();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and($payment->user->refresh()->balance)->toBe(500_00)
        ->and(BalanceOperation::query()->where(column: 'type', operator: '=', value: BalanceOperationType::TopUp)->count())->toBe(1);
});

test('уведомление из чужой сети получает отказ и ничего не применяет', function (): void {
    Http::fake();

    $payment = paymentAwaitingConfirmation();

    sendNotification(source: '198.51.100.7')->assertForbidden();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
        ->and($payment->user->refresh()->balance)->toBe(0);

    Http::assertNothingSent();
});

test('уведомление о неизвестном платеже принимается и ничего не меняет', function (): void {
    Http::fake();

    paymentAwaitingConfirmation();

    sendNotification(providerPaymentId: 'provider-payment-неизвестный')->assertNoContent();

    Http::assertNothingSent();
});

test('недоступность провайдера при уведомлении даёт ответ, по которому провайдер повторит', function (): void {
    Http::fake([
        'provider.test/v3/payments/*' => Http::response(['type' => 'error'], 500),
    ]);

    $payment = paymentAwaitingConfirmation();

    sendNotification()->assertStatus(502);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
        ->and($payment->user->refresh()->balance)->toBe(0);
});

test('досверка зачисляет платёж, по которому уведомление не дошло', function (): void {
    fakePaidState();

    $payment = paymentAwaitingConfirmation();
    $payment->created_at = now()->subMinutes(3);
    $payment->save();

    expect(app(ReconcilePendingPayments::class)->handle())->toBe(1)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and($payment->user->refresh()->balance)->toBe(500_00);
});

test('досверка не трогает платёж моложе периода ожидания подтверждения', function (): void {
    Http::fake();

    $payment = paymentAwaitingConfirmation();

    expect(app(ReconcilePendingPayments::class)->handle())->toBe(0)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Pending);

    Http::assertNothingSent();
});

test('досверка закрывает платёж, просроченный сверх предельного срока', function (): void {
    Http::fake([
        'provider.test/v3/payments/*' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'pending',
        ]),
    ]);

    $payment = paymentAwaitingConfirmation();
    $payment->created_at = now()->subMinutes(61);
    $payment->save();

    app(ReconcilePendingPayments::class)->handle();

    $payment->refresh();

    expect($payment->status)->toBe(PaymentStatus::Canceled)
        ->and($payment->cancellation_reason)->toBe(Payment::EXPIRED_CANCELLATION_REASON)
        ->and($payment->user->refresh()->balance)->toBe(0);
});

test('недоступность провайдера оставляет платёж досверке следующего прогона', function (): void {
    Http::fake([
        'provider.test/v3/payments/*' => Http::response(['type' => 'error'], 500),
    ]);

    $payment = paymentAwaitingConfirmation();
    $payment->created_at = now()->subMinutes(3);
    $payment->save();

    expect(app(ReconcilePendingPayments::class)->handle())->toBe(0)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Pending);
});

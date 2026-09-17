<?php

declare(strict_types=1);

use App\Data\Billing\PaymentCreationData;
use App\Enums\PaymentStatus;
use App\Integrations\Contracts\PaymentProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Config::set('yookassa.shop_id', '123456');
    Config::set('yookassa.secret_key', 'test-secret');
    Config::set('yookassa.api_url', 'https://provider.test/v3');
    Config::set('yookassa.vat_code', 1);

    Http::preventStrayRequests();
});

/**
 * Запрос на создание платежа на 500 ₽.
 */
function paymentCreationRequest(): PaymentCreationData
{
    return new PaymentCreationData(
        amount: 500_00,
        description: 'Пополнение баланса',
        returnUrl: 'https://app.test/account/transactions',
        receiptEmail: 'user@example.test',
        idempotencyKey: 'topup:00000000-0000-4000-8000-000000000001',
    );
}

test('создание платежа отдаёт идентификатор и адрес страницы оплаты', function (): void {
    Http::fake([
        'provider.test/v3/payments' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'pending',
            'confirmation' => [
                'type' => 'redirect',
                'confirmation_url' => 'https://provider.test/checkout/provider-payment-1',
            ],
        ]),
    ]);

    $result = app(PaymentProvider::class)->createPayment(paymentCreationRequest());

    expect($result->isProviderAvailable)->toBeTrue()
        ->and($result->providerPaymentId)->toBe('provider-payment-1')
        ->and($result->status)->toBe(PaymentStatus::Pending)
        ->and($result->confirmationUrl)->toBe('https://provider.test/checkout/provider-payment-1');
});

test('запрос создания платежа несёт ключ идемпотентности, сумму и чек', function (): void {
    Http::fake([
        'provider.test/v3/payments' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'pending',
            'confirmation' => ['confirmation_url' => 'https://provider.test/checkout/provider-payment-1'],
        ]),
    ]);

    app(PaymentProvider::class)->createPayment(paymentCreationRequest());

    Http::assertSent(function (Request $request): bool {
        $body = $request->data();

        return $request->hasHeader('Idempotence-Key', 'topup:00000000-0000-4000-8000-000000000001')
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('123456:test-secret'))
            && $body['amount']['value'] === '500.00'
            && $body['amount']['currency'] === 'RUB'
            && $body['capture'] === true
            && $body['confirmation']['return_url'] === 'https://app.test/account/transactions'
            && $body['receipt']['customer']['email'] === 'user@example.test'
            && $body['receipt']['items'][0]['description'] === 'Пополнение баланса'
            && $body['receipt']['items'][0]['amount']['value'] === '500.00'
            && $body['receipt']['items'][0]['vat_code'] === 1
            && $body['receipt']['items'][0]['payment_subject'] === 'service'
            && $body['receipt']['items'][0]['payment_mode'] === 'full_payment';
    });
});

test('запрос создания платежа не несёт о пользователе ничего, кроме адреса чека', function (): void {
    Http::fake([
        'provider.test/v3/payments' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'pending',
            'confirmation' => ['confirmation_url' => 'https://provider.test/checkout/provider-payment-1'],
        ]),
    ]);

    app(PaymentProvider::class)->createPayment(paymentCreationRequest());

    Http::assertSent(function (Request $request): bool {
        $body = $request->data();

        return ! array_key_exists('metadata', $body)
            && ! array_key_exists('customer_id', $body)
            && array_keys($body['receipt']['customer']) === ['email'];
    });
});

test('ошибка провайдера при создании платежа даёт недоступность', function (): void {
    Http::fake([
        'provider.test/v3/payments' => Http::response(['type' => 'error'], 500),
    ]);

    $result = app(PaymentProvider::class)->createPayment(paymentCreationRequest());

    expect($result->isProviderAvailable)->toBeFalse()
        ->and($result->confirmationUrl)->toBeNull();
});

test('сетевой отказ при создании платежа даёт недоступность', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('Соединение не установлено'));

    $result = app(PaymentProvider::class)->createPayment(paymentCreationRequest());

    expect($result->isProviderAvailable)->toBeFalse()
        ->and($result->providerPaymentId)->toBeNull();
});

test('опрос состояния разбирает оплаченный платёж', function (): void {
    Http::fake([
        'provider.test/v3/payments/provider-payment-1' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'succeeded',
            'paid' => true,
            'amount' => ['value' => '499.00', 'currency' => 'RUB'],
        ]),
    ]);

    $state = app(PaymentProvider::class)->paymentState('provider-payment-1');

    expect($state->isProviderAvailable)->toBeTrue()
        ->and($state->status)->toBe(PaymentStatus::Paid)
        ->and($state->paidAmount)->toBe(499_00);
});

test('опрос состояния разбирает отменённый платёж с причиной', function (): void {
    Http::fake([
        'provider.test/v3/payments/provider-payment-1' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'canceled',
            'cancellation_details' => ['party' => 'yoo_money', 'reason' => 'payment_expired'],
        ]),
    ]);

    $state = app(PaymentProvider::class)->paymentState('provider-payment-1');

    expect($state->status)->toBe(PaymentStatus::Canceled)
        ->and($state->cancellationReason)->toBe('payment_expired');
});

test('опрос состояния разбирает платёж, ждущий оплаты', function (): void {
    Http::fake([
        'provider.test/v3/payments/provider-payment-1' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'pending',
        ]),
    ]);

    $state = app(PaymentProvider::class)->paymentState('provider-payment-1');

    expect($state->status)->toBe(PaymentStatus::Pending)
        ->and($state->paidAmount)->toBeNull();
});

test('неизвестное состояние платежа считается недоступностью провайдера', function (): void {
    Http::fake([
        'provider.test/v3/payments/provider-payment-1' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'что-то новое',
        ]),
    ]);

    $state = app(PaymentProvider::class)->paymentState('provider-payment-1');

    expect($state->isProviderAvailable)->toBeFalse()
        ->and($state->status)->toBeNull();
});

test('сетевой отказ при опросе состояния даёт недоступность', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('Соединение не установлено'));

    $state = app(PaymentProvider::class)->paymentState('provider-payment-1');

    expect($state->isProviderAvailable)->toBeFalse();
});

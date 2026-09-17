<?php

declare(strict_types=1);

use App\Data\Billing\PaymentCreationData;
use App\Data\Billing\RefundCreationData;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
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

/**
 * Запрос на создание возврата: выплата 300 ₽ по известному платежу.
 */
function refundCreationRequest(): RefundCreationData
{
    return new RefundCreationData(
        providerPaymentId: 'provider-payment-1',
        amount: 300_00,
        description: 'Возврат неиспользованного остатка',
        receiptItemDescription: 'Пополнение баланса',
        receiptEmail: 'user@example.test',
        idempotencyKey: 'refund:00000000-0000-4000-8000-000000000002',
    );
}

test('создание возврата отдаёт его идентификатор и состояние', function (): void {
    Http::fake([
        'provider.test/v3/refunds' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'pending',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '300.00', 'currency' => 'RUB'],
        ]),
    ]);

    $result = app(PaymentProvider::class)->createRefund(refundCreationRequest());

    expect($result->isProviderAvailable)->toBeTrue()
        ->and($result->providerRefundId)->toBe('provider-refund-1')
        ->and($result->status)->toBe(RefundStatus::Pending);
});

test('запрос создания возврата несёт ключ идемпотентности заголовком, платёж и чек на сумму выплаты', function (): void {
    Http::fake([
        'provider.test/v3/refunds' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'succeeded',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '300.00', 'currency' => 'RUB'],
        ]),
    ]);

    app(PaymentProvider::class)->createRefund(refundCreationRequest());

    Http::assertSent(function (Request $request): bool {
        $body = $request->data();

        return $request->hasHeader('Idempotence-Key', 'refund:00000000-0000-4000-8000-000000000002')
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('123456:test-secret'))
            && $body['payment_id'] === 'provider-payment-1'
            && $body['amount']['value'] === '300.00'
            && $body['amount']['currency'] === 'RUB'
            && $body['description'] === 'Возврат неиспользованного остатка'
            && $body['receipt']['customer']['email'] === 'user@example.test'
            && array_keys($body['receipt']['customer']) === ['email']
            && $body['receipt']['items'][0]['description'] === 'Пополнение баланса'
            && $body['receipt']['items'][0]['quantity'] === '1'
            && $body['receipt']['items'][0]['amount']['value'] === '300.00'
            && $body['receipt']['items'][0]['vat_code'] === 1
            && $body['receipt']['items'][0]['payment_subject'] === 'service'
            && $body['receipt']['items'][0]['payment_mode'] === 'full_payment';
    });
});

test('отказ в возврате приходит разобранным ответом с причиной', function (): void {
    // Настоящий отказ — нехватка средств на счёте магазина, истёкший срок
    // платежа, отклонение банком — ЮKassa отдаёт ответом 200 с состоянием
    // `canceled` и объектом причины, а не ошибкой запроса.
    Http::fake([
        'provider.test/v3/refunds' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'canceled',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '300.00', 'currency' => 'RUB'],
            'cancellation_details' => ['party' => 'yoo_money', 'reason' => 'insufficient_funds'],
        ]),
    ]);

    $result = app(PaymentProvider::class)->createRefund(refundCreationRequest());

    expect($result->isProviderAvailable)->toBeTrue()
        ->and($result->providerRefundId)->toBe('provider-refund-1')
        ->and($result->status)->toBe(RefundStatus::Canceled)
        ->and($result->cancellationReason)->toBe('insufficient_funds');
});

test('ошибка запроса при создании возврата даёт неизвестный исход, а не отказ', function (int $status): void {
    // Ответ с кодом ошибки отказом в возврате не считается: «сумма больше
    // доступной к возврату» проходит после отмены соседнего возврата по тому же
    // платежу, права чинятся ключом, а ошибочная отмена стоит двойной выплаты.
    Http::fake([
        'provider.test/v3/refunds' => Http::response(['type' => 'error'], $status),
    ]);

    $result = app(PaymentProvider::class)->createRefund(refundCreationRequest());

    expect($result->isProviderAvailable)->toBeFalse()
        ->and($result->providerRefundId)->toBeNull()
        ->and($result->status)->toBeNull();
})->with([400, 401, 403, 404, 429, 500]);

test('сетевой отказ при создании возврата даёт неизвестный исход', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('Соединение не установлено'));

    $result = app(PaymentProvider::class)->createRefund(refundCreationRequest());

    expect($result->isProviderAvailable)->toBeFalse();
});

test('непонятный ответ на создание возврата даёт неизвестный исход', function (): void {
    Http::fake([
        'provider.test/v3/refunds' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'что-то новое',
        ]),
    ]);

    $result = app(PaymentProvider::class)->createRefund(refundCreationRequest());

    expect($result->isProviderAvailable)->toBeFalse()
        ->and($result->status)->toBeNull();
});

test('опрос состояния разбирает исполненный возврат с платежом и суммой', function (): void {
    Http::fake([
        'provider.test/v3/refunds/provider-refund-1' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'succeeded',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '300.00', 'currency' => 'RUB'],
        ]),
    ]);

    $state = app(PaymentProvider::class)->refundState('provider-refund-1');

    expect($state->isProviderAvailable)->toBeTrue()
        ->and($state->status)->toBe(RefundStatus::Succeeded)
        ->and($state->providerPaymentId)->toBe('provider-payment-1')
        ->and($state->amount)->toBe(300_00);
});

test('опрос состояния разбирает отменённый возврат с причиной', function (): void {
    Http::fake([
        'provider.test/v3/refunds/provider-refund-1' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'canceled',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '300.00', 'currency' => 'RUB'],
            'cancellation_details' => ['party' => 'yoo_money', 'reason' => 'insufficient_funds'],
        ]),
    ]);

    $state = app(PaymentProvider::class)->refundState('provider-refund-1');

    expect($state->status)->toBe(RefundStatus::Canceled)
        ->and($state->cancellationReason)->toBe('insufficient_funds');
});

test('опрос состояния разбирает возврат в ожидании', function (): void {
    Http::fake([
        'provider.test/v3/refunds/provider-refund-1' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'pending',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '300.00', 'currency' => 'RUB'],
        ]),
    ]);

    $state = app(PaymentProvider::class)->refundState('provider-refund-1');

    expect($state->status)->toBe(RefundStatus::Pending)
        ->and($state->providerPaymentId)->toBe('provider-payment-1');
});

test('неизвестное состояние возврата считается недоступностью провайдера', function (): void {
    Http::fake([
        'provider.test/v3/refunds/provider-refund-1' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'что-то новое',
        ]),
    ]);

    $state = app(PaymentProvider::class)->refundState('provider-refund-1');

    expect($state->isProviderAvailable)->toBeFalse()
        ->and($state->status)->toBeNull();
});

test('исполненный возврат без платежа или суммы считается недоступностью провайдера', function (): void {
    Http::fake([
        'provider.test/v3/refunds/provider-refund-1' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'succeeded',
        ]),
    ]);

    $state = app(PaymentProvider::class)->refundState('provider-refund-1');

    expect($state->isProviderAvailable)->toBeFalse()
        ->and($state->status)->toBeNull();
});

test('сетевой отказ при опросе состояния возврата даёт недоступность', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('Соединение не установлено'));

    $state = app(PaymentProvider::class)->refundState('provider-refund-1');

    expect($state->isProviderAvailable)->toBeFalse();
});

test('состояние оплаченного платежа несёт полученное магазином', function (): void {
    Http::fake([
        'provider.test/v3/payments/provider-payment-1' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'succeeded',
            'paid' => true,
            'amount' => ['value' => '500.00', 'currency' => 'RUB'],
            'income_amount' => ['value' => '482.50', 'currency' => 'RUB'],
        ]),
    ]);

    $state = app(PaymentProvider::class)->paymentState('provider-payment-1');

    expect($state->paidAmount)->toBe(500_00)
        ->and($state->incomeAmount)->toBe(482_50);
});

test('платёж без полученного магазином остаётся применимым', function (): void {
    Http::fake([
        'provider.test/v3/payments/provider-payment-1' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'succeeded',
            'paid' => true,
            'amount' => ['value' => '500.00', 'currency' => 'RUB'],
        ]),
    ]);

    $state = app(PaymentProvider::class)->paymentState('provider-payment-1');

    expect($state->status)->toBe(PaymentStatus::Paid)
        ->and($state->paidAmount)->toBe(500_00)
        ->and($state->incomeAmount)->toBeNull();
});

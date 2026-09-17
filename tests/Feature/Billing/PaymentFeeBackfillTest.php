<?php

declare(strict_types=1);

use App\Actions\Billing\BackfillPaymentFees;
use App\Models\Payment;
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
 * Состояние платежа у провайдера: комиссия выводится из суммы платежа
 * и суммы, которую получил магазин.
 */
function fakePaymentStateWithIncome(string $income = '482.50'): void
{
    Http::fake([
        'provider.test/v3/payments/*' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'succeeded',
            'amount' => ['value' => '500.00', 'currency' => 'RUB'],
            'income_amount' => ['value' => $income, 'currency' => 'RUB'],
        ]),
    ]);
}

test('комиссия дозапрашивается и сохраняется у платежа без неё', function (): void {
    fakePaymentStateWithIncome();

    $payment = Payment::factory()->paid()->create([
        'user_id' => User::factory(),
        'amount' => 500_00,
        'provider_fee' => null,
        'provider_payment_id' => 'provider-payment-1',
    ]);

    expect(app(BackfillPaymentFees::class)->handle())->toBe(1)
        ->and($payment->refresh()->provider_fee)->toBe(17_50);
});

test('платёж с сохранённой комиссией запроса не получает', function (): void {
    Payment::factory()->paid()->create([
        'user_id' => User::factory(),
        'amount' => 500_00,
        'provider_fee' => 17_50,
        'provider_payment_id' => 'provider-payment-1',
    ]);

    expect(app(BackfillPaymentFees::class)->handle())->toBe(0);

    Http::assertNothingSent();
});

test('неоплаченный платёж комиссии не дозапрашивает', function (): void {
    Payment::factory()->create([
        'user_id' => User::factory(),
        'amount' => 500_00,
        'provider_fee' => null,
        'provider_payment_id' => 'provider-payment-1',
    ]);

    expect(app(BackfillPaymentFees::class)->handle())->toBe(0);

    Http::assertNothingSent();
});

test('недоступность провайдера комиссию не выдумывает', function (): void {
    Http::fake(['provider.test/v3/payments/*' => Http::response(['type' => 'error'], 500)]);

    $payment = Payment::factory()->paid()->create([
        'user_id' => User::factory(),
        'amount' => 500_00,
        'provider_fee' => null,
        'provider_payment_id' => 'provider-payment-1',
    ]);

    expect(app(BackfillPaymentFees::class)->handle())->toBe(0)
        ->and($payment->refresh()->provider_fee)->toBeNull();
});

test('команда сообщает число сохранённых комиссий', function (): void {
    fakePaymentStateWithIncome();

    Payment::factory()->paid()->create([
        'user_id' => User::factory(),
        'amount' => 500_00,
        'provider_fee' => null,
        'provider_payment_id' => 'provider-payment-1',
    ]);

    $this->artisan('payments:backfill-fees')
        ->expectsOutputToContain('Комиссий сохранено: 1.')
        ->assertSuccessful();
});

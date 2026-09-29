<?php

declare(strict_types=1);

use App\Enums\PaymentStatus;
use App\Livewire\App\AccountHeader;
use App\Models\Payment;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    Config::set('yookassa.shop_id', '123456');
    Config::set('yookassa.secret_key', 'test-secret');
    Config::set('yookassa.api_url', 'https://provider.test/v3');
    Config::set('billing.minimum_top_up_kopecks', 100_00);
    Config::set('billing.quick_top_up_amounts_kopecks', [500_00, 1_000_00]);

    Http::preventStrayRequests();
});

/**
 * Провайдер заводит платёж и отдаёт страницу оплаты.
 */
function fakeCreatedPayment(string $confirmationUrl = 'https://provider.test/checkout/provider-payment-1'): void
{
    Http::fake([
        'provider.test/v3/payments' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'pending',
            'confirmation' => ['confirmation_url' => $confirmationUrl],
        ]),
    ]);
}

test('кнопка пополнения и модалка видны вошедшему пользователю', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(AccountHeader::class)
        ->assertSeeText('Пополнить')
        ->assertSet('showTopUp', false)
        ->set('amount', '1000')
        ->set('showTopUp', true)
        ->assertSet('showTopUp', true)
        ->assertSet('amount', '1000')
        ->assertSeeText('Пополнить баланс')
        ->assertSeeText('Минимальная сумма пополнения — 100 ₽')
        ->assertSeeText('500 ₽')
        ->assertSeeText('1 000 ₽')
        ->assertDontSeeText('500,00 ₽')
        ->assertDontSeeText('1 000,00 ₽');
});

test('исправленная сумма принимается после ошибки валидации', function (): void {
    fakeCreatedPayment();
    $this->actingAs(User::factory()->create());

    Livewire::test(AccountHeader::class)
        ->set('showTopUp', true)
        ->set('amount', '99')
        ->call('startTopUp')
        ->assertHasErrors('amount')
        ->set('amount', '1000')
        ->call('startTopUp')
        ->assertHasNoErrors()
        ->assertRedirect('https://provider.test/checkout/provider-payment-1');

    expect(Payment::query()->sole()->amount)->toBe(1_000_00);
});

test('дробная запись суммы платежа не создаёт', function (string $amount): void {
    fakeCreatedPayment();
    $this->actingAs(User::factory()->create());

    Livewire::test(AccountHeader::class)
        ->set('amount', '1000')
        ->set('showTopUp', true)
        ->set('amount', $amount)
        ->call('startTopUp')
        ->assertHasErrors('amount')
        ->assertSeeText('Укажите сумму в целых рублях, без копеек.')
        ->assertNoRedirect();

    expect(Payment::query()->count())->toBe(0);
    Http::assertNothingSent();
})->with(['100.50', '100,50', '100.00', '1e3']);

test('сумма ниже минимума платежа не создаёт', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(AccountHeader::class)
        ->set('amount', '1000')
        ->set('showTopUp', true)
        ->set('amount', '99')
        ->call('startTopUp')
        ->assertHasErrors('amount')
        ->assertSeeText('Минимальная сумма пополнения — 100 рублей.')
        ->assertDontSeeText('100.00');

    expect(Payment::query()->count())->toBe(0);
});

test('нечисловая сумма платежа не создаёт', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(AccountHeader::class)
        ->set('amount', '1000')
        ->set('showTopUp', true)
        ->set('amount', 'пятьсот')
        ->call('startTopUp')
        ->assertHasErrors('amount');

    expect(Payment::query()->count())->toBe(0);
});

test('сумма по умолчанию создаёт платёж в ожидании и уводит на страницу оплаты', function (): void {
    fakeCreatedPayment();

    $user = User::factory()->create(['balance' => 0]);
    $this->actingAs($user);

    Livewire::test(AccountHeader::class)
        ->set('amount', '1000')
        ->set('showTopUp', true)
        ->call('startTopUp')
        ->assertHasNoErrors()
        ->assertRedirect('https://provider.test/checkout/provider-payment-1');

    $payment = Payment::query()->sole();

    expect($payment->user_id)->toBe($user->id)
        ->and($payment->amount)->toBe(1_000_00)
        ->and($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->provider_payment_id)->toBe('provider-payment-1')
        ->and($payment->confirmation_url)->toBe('https://provider.test/checkout/provider-payment-1')
        ->and($payment->idempotency_key)->toStartWith('topup:')
        ->and($user->refresh()->balance)->toBe(0);
});

test('выбранная сумма передаётся на сервер в рублях', function (): void {
    fakeCreatedPayment();
    $this->actingAs(User::factory()->create());

    Livewire::test(AccountHeader::class)
        ->set('showTopUp', true)
        ->set('amount', '500')
        ->call('startTopUp')
        ->assertHasNoErrors()
        ->assertRedirect('https://provider.test/checkout/provider-payment-1');

    expect(Payment::query()->sole()->amount)->toBe(500_00);
});

test('недоступность провайдера закрывает платёж отменой и баланс не двигает', function (): void {
    Http::fake([
        'provider.test/v3/payments' => Http::response(['type' => 'error'], 500),
    ]);

    $user = User::factory()->create(['balance' => 0]);
    $this->actingAs($user);

    Livewire::test(AccountHeader::class)
        ->set('amount', '1000')
        ->set('showTopUp', true)
        ->set('amount', '500')
        ->call('startTopUp')
        ->assertNoRedirect()
        ->assertSet('showTopUp', false);

    $payment = Payment::query()->sole();

    expect($payment->status)->toBe(PaymentStatus::Canceled)
        ->and($payment->cancellation_reason)->toBe(Payment::PROVIDER_UNAVAILABLE_CANCELLATION_REASON)
        ->and($payment->confirmation_url)->toBeNull()
        ->and($user->refresh()->balance)->toBe(0)
        ->and($user->balanceOperations()->count())->toBe(0);
});

test('превышение частоты попыток второго платежа не создаёт', function (): void {
    $created = 0;

    Http::fake([
        'provider.test/v3/payments' => function () use (&$created): PromiseInterface {
            $created++;

            return Http::response([
                'id' => 'provider-payment-'.$created,
                'status' => 'pending',
                'confirmation' => ['confirmation_url' => 'https://provider.test/checkout/provider-payment-'.$created],
            ]);
        },
    ]);

    $this->actingAs(User::factory()->create());

    $component = Livewire::test(AccountHeader::class)->set('amount', '1000')
        ->set('showTopUp', true);

    foreach (range(1, 3) as $attempt) {
        $component->set('amount', '500')->call('startTopUp')->assertHasNoErrors();
    }

    $component->set('amount', '500')->call('startTopUp')->assertHasErrors('amount');

    expect(Payment::query()->count())->toBe(3);
});

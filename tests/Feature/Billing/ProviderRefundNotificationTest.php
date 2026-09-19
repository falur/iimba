<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyRefundNotification;
use App\Actions\Billing\HoldFunds;
use App\Actions\Billing\ResendUnsentRefunds;
use App\Enums\BalanceOperationType;
use App\Enums\RefundOrigin;
use App\Enums\RefundStatus;
use App\Models\BalanceOperation;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/** Адрес из опубликованного перечня сетей провайдера. */
const REFUND_NOTIFICATION_SOURCE = '185.71.76.1';

beforeEach(function (): void {
    Config::set('yookassa.shop_id', '123456');
    Config::set('yookassa.secret_key', 'test-secret');
    Config::set('yookassa.api_url', 'https://provider.test/v3');

    Http::preventStrayRequests();
});

/**
 * Оплаченный платёж пользователя с известной фактической комиссией.
 */
function paymentWithBalance(int $balance = 500_00): Payment
{
    $user = User::factory()->create(['balance' => $balance]);

    return Payment::factory()->paid()->create([
        'user_id' => $user->getKey(),
        'amount' => 500_00,
        'provider_fee' => 17_50,
        'provider_payment_id' => 'provider-payment-1',
    ]);
}

/**
 * Провайдер отвечает исполненным возвратом по этому платежу.
 */
function fakeSucceededRefundState(string $value = '200.00', string $paymentId = 'provider-payment-1'): void
{
    Http::fake([
        'provider.test/v3/refunds/*' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'succeeded',
            'payment_id' => $paymentId,
            'amount' => ['value' => $value, 'currency' => 'RUB'],
        ]),
    ]);
}

/**
 * Уведомление провайдера с адреса его сети.
 *
 * @param  array<string, mixed>  $payload
 */
function sendProviderNotification(array $payload): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => REFUND_NOTIFICATION_SOURCE])->postJson(
        route('payments.yookassa.notification'),
        $payload,
    );
}

/**
 * Собственный возврат в ожидании, не дошедший до провайдера: идентификатора
 * возврата у него ещё нет, а средства под него заморожены удержанием.
 */
function unsentOwnRefund(Payment $payment): PaymentRefund
{
    $refund = PaymentRefund::factory()->unsent()->create([
        'payment_id' => $payment->getKey(),
        'amount' => 100_00,
        'payout_amount' => 96_50,
        'fee_amount' => 3_50,
    ]);

    app(HoldFunds::class)->handle(
        user: $payment->user,
        amount: 100_00,
        idempotencyKey: $refund->idempotency_key.':hold',
        subject: $refund,
    );

    return $refund;
}

/**
 * Уведомление об исполненном возврате.
 */
function sendRefundNotification(string $providerRefundId = 'provider-refund-1'): TestResponse
{
    return sendProviderNotification([
        'type' => 'notification',
        'event' => 'refund.succeeded',
        'object' => ['id' => $providerRefundId],
    ]);
}

test('уведомление о неизвестном возврате заводит его и списывает возвращённую сумму без комиссии', function (): void {
    fakeSucceededRefundState();

    $payment = paymentWithBalance();

    sendRefundNotification()->assertNoContent();

    $refund = PaymentRefund::query()->firstOrFail();

    expect($refund->origin)->toBe(RefundOrigin::ProviderDashboard)
        ->and($refund->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->amount)->toBe(200_00)
        ->and($refund->payout_amount)->toBe(200_00)
        ->and($refund->fee_amount)->toBe(0)
        ->and($refund->provider_refund_id)->toBe('provider-refund-1')
        ->and($refund->author_id)->toBeNull()
        ->and($refund->payment_id)->toBe($payment->id)
        ->and($payment->user->refresh()->balance)->toBe(300_00);

    $operations = BalanceOperation::query()
        ->where(column: 'subject_id', operator: '=', value: $refund->id)
        ->get();

    expect($operations)->toHaveCount(1)
        ->and($operations->first()?->type)->toBe(BalanceOperationType::Refund)
        ->and($operations->first()?->amount)->toBe(200_00);
});

test('возврат со стороны провайдера уводит баланс в минус, если остатка не хватило', function (): void {
    fakeSucceededRefundState();

    $payment = paymentWithBalance(balance: 50_00);

    sendRefundNotification()->assertNoContent();

    expect($payment->user->refresh()->balance)->toBe(-150_00);
});

test('сбой списания не оставляет отражённый возврат без операции журнала', function (): void {
    fakeSucceededRefundState();

    $payment = paymentWithBalance();

    // Списание обрывается уже после вставки записи журнала — так обрывают его
    // потерянная блокировка строки пользователя и перезапуск воркера.
    $failing = true;

    DB::listen(function (QueryExecuted $query) use (&$failing): void {
        if ($failing && str_starts_with(haystack: $query->sql, needle: 'insert into') && str_contains(haystack: $query->sql, needle: 'balance_operations')) {
            throw new RuntimeException('Списание не прошло');
        }
    });

    expect(fn (): bool => app(ApplyRefundNotification::class)->handle('provider-refund-1'))
        ->toThrow(RuntimeException::class);

    // Запись возврата откатывается вместе со списанием: останься она в базе,
    // возврат считался бы исполненным, а денег с баланса никто бы не снял —
    // вернуться к этому списанию потом уже некому.
    expect(PaymentRefund::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0)
        ->and($payment->user->refresh()->balance)->toBe(500_00);

    $failing = false;

    sendRefundNotification()->assertNoContent();

    expect(PaymentRefund::query()->count())->toBe(1)
        ->and($payment->user->refresh()->balance)->toBe(300_00);

    $operation = BalanceOperation::query()->firstOrFail();

    expect($operation->type)->toBe(BalanceOperationType::Refund)
        ->and($operation->amount)->toBe(200_00);
});

test('повторная доставка уведомления второй записи и второго списания не создаёт', function (): void {
    fakeSucceededRefundState();

    $payment = paymentWithBalance();

    sendRefundNotification()->assertNoContent();
    sendRefundNotification()->assertNoContent();

    expect(PaymentRefund::query()->count())->toBe(1)
        ->and($payment->user->refresh()->balance)->toBe(300_00);
});

test('уведомление о своём возврате применяет его состояние', function (): void {
    fakeSucceededRefundState(value: '96.50');

    $payment = paymentWithBalance();
    $refund = PaymentRefund::factory()->create([
        'payment_id' => $payment->getKey(),
        'amount' => 100_00,
        'payout_amount' => 96_50,
        'fee_amount' => 3_50,
        'provider_refund_id' => 'provider-refund-1',
    ]);

    app(HoldFunds::class)->handle(
        user: $payment->user,
        amount: 100_00,
        idempotencyKey: $refund->idempotency_key.':hold',
        subject: $refund,
    );

    sendRefundNotification()->assertNoContent();

    expect($refund->refresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->origin)->toBe(RefundOrigin::Administration)
        ->and(PaymentRefund::query()->count())->toBe(1)
        ->and($payment->user->refresh()->balance)->toBe(400_00);

    expect(BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::RefundFee)
        ->count())->toBe(1);
});

test('уведомление по платежу, которого нет, принимается без действий', function (): void {
    fakeSucceededRefundState(paymentId: 'provider-payment-unknown');

    paymentWithBalance();

    sendRefundNotification()->assertNoContent();

    expect(PaymentRefund::query()->count())->toBe(0);
});

test('недоступность провайдера при опросе возврата просит повторить уведомление', function (): void {
    Http::fake(['provider.test/v3/refunds/*' => Http::response(['type' => 'error'], 500)]);

    paymentWithBalance();

    sendRefundNotification()->assertStatus(502);

    expect(PaymentRefund::query()->count())->toBe(0);
});

test('событие платежа идёт прежним путём', function (): void {
    Http::fake([
        'provider.test/v3/payments/*' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'succeeded',
            'amount' => ['value' => '500.00', 'currency' => 'RUB'],
            'income_amount' => ['value' => '482.50', 'currency' => 'RUB'],
        ]),
    ]);

    $user = User::factory()->create(['balance' => 0]);
    $payment = Payment::factory()->create([
        'user_id' => $user->getKey(),
        'amount' => 500_00,
        'provider_payment_id' => 'provider-payment-1',
    ]);

    sendProviderNotification([
        'type' => 'notification',
        'event' => 'payment.succeeded',
        'object' => ['id' => 'provider-payment-1'],
    ])->assertNoContent();

    expect($payment->refresh()->provider_fee)->toBe(17_50)
        ->and($user->refresh()->balance)->toBe(500_00)
        ->and(PaymentRefund::query()->count())->toBe(0);
});

test('чужое событие принимается без действий', function (): void {
    $payment = paymentWithBalance();

    sendProviderNotification([
        'type' => 'notification',
        'event' => 'deal.closed',
        'object' => ['id' => 'provider-deal-1'],
    ])->assertNoContent();

    expect(PaymentRefund::query()->count())->toBe(0)
        ->and($payment->user->refresh()->balance)->toBe(500_00);
});

test('уведомление о возврате из чужой сети отклоняется', function (): void {
    $payment = paymentWithBalance();

    test()->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->postJson(
        route('payments.yookassa.notification'),
        ['type' => 'notification', 'event' => 'refund.succeeded', 'object' => ['id' => 'provider-refund-1']],
    )->assertForbidden();

    expect(PaymentRefund::query()->count())->toBe(0)
        ->and($payment->user->refresh()->balance)->toBe(500_00);
});

test('уведомление о возврате, который приложение начинало, второй записи не заводит', function (): void {
    // Свой возврат идентификатора ещё не получил, и поиск по идентификатору
    // его не находит. Сопоставить по платежу и сумме нельзя: суммы сходятся
    // у разных событий. Уведомление откладывается — провайдер повторяет сутки.
    fakeSucceededRefundState(value: '96.50');

    $payment = paymentWithBalance();
    $refund = unsentOwnRefund($payment);

    sendRefundNotification()->assertStatus(502);

    expect(PaymentRefund::query()->count())->toBe(1)
        ->and($refund->refresh()->status)->toBe(RefundStatus::Pending)
        ->and($refund->provider_refund_id)->toBeNull()
        ->and($payment->user->refresh()->balance)->toBe(500_00);
});

test('после досылки то же уведомление применяет состояние своего возврата', function (): void {
    Http::fake([
        'provider.test/v3/refunds' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'pending',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '96.50', 'currency' => 'RUB'],
        ]),
        'provider.test/v3/refunds/*' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'succeeded',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '96.50', 'currency' => 'RUB'],
        ]),
    ]);

    $payment = paymentWithBalance();
    $refund = unsentOwnRefund($payment);

    sendRefundNotification()->assertStatus(502);

    // Сторож повторяет создание тем же ключом идемпотентности: ЮKassa вернёт
    // по нему тот же возврат, и идентификатор попадёт в нашу запись.
    $this->travel(11)->minutes();

    expect(app(ResendUnsentRefunds::class)->handle())->toBe(1)
        ->and($refund->refresh()->provider_refund_id)->toBe('provider-refund-1');

    sendRefundNotification()->assertNoContent();

    expect(PaymentRefund::query()->count())->toBe(1)
        ->and($refund->refresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->origin)->toBe(RefundOrigin::Administration)
        ->and($payment->user->refresh()->balance)->toBe(400_00);
});

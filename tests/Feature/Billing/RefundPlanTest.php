<?php

declare(strict_types=1);

use App\Actions\Billing\CalculateRefundPlan;
use App\Actions\Billing\HoldFunds;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Config::set('yookassa.shop_id', '123456');
    Config::set('yookassa.secret_key', 'test-secret');
    Config::set('yookassa.api_url', 'https://provider.test/v3');

    // Ни одного обращения к провайдеру расчёт не делает: он стоит на пути
    // отрисовки окна администратора и считает всё по своей базе.
    Http::preventStrayRequests();
});

/**
 * Оплаченный платёж пользователя с сохранённой фактической комиссией.
 */
function paidPayment(User $user, int $amount, ?int $providerFee, string $paidAt = '2026-09-01 10:00:00'): Payment
{
    return Payment::factory()->paid()->create([
        'user_id' => $user->getKey(),
        'amount' => $amount,
        'provider_fee' => $providerFee,
        'paid_at' => $paidAt,
    ]);
}

test('расчёт потолка к провайдеру не обращается', function (): void {
    $user = User::factory()->create(['balance' => 900_00]);
    paidPayment(user: $user, amount: 500_00, providerFee: 17_50, paidAt: '2026-09-05 10:00:00');
    paidPayment(user: $user, amount: 300_00, providerFee: 10_00, paidAt: '2026-09-01 10:00:00');

    $plan = app(CalculateRefundPlan::class)->handle(user: $user, amount: 600_00);

    expect($plan->covers(600_00))->toBeTrue();

    Http::assertNothingSent();
});

test('число запросов к базе не растёт с числом платежей', function (): void {
    $user = User::factory()->create(['balance' => 900_00]);

    foreach (range(1, 3) as $index) {
        paidPayment(user: $user, amount: 100_00, providerFee: 3_50, paidAt: sprintf('2026-09-0%d 10:00:00', $index));
    }

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    app(CalculateRefundPlan::class)->handle($user);
    $threePayments = $queries;

    foreach (range(4, 9) as $index) {
        paidPayment(user: $user, amount: 100_00, providerFee: 3_50, paidAt: sprintf('2026-09-0%d 10:00:00', $index));
    }

    $queries = 0;
    app(CalculateRefundPlan::class)->handle($user);

    expect($queries)->toBe($threePayments);
});

test('потолок ограничен доступным балансом', function (): void {
    $user = User::factory()->create(['balance' => 200_00]);
    paidPayment(user: $user, amount: 500_00, providerFee: 17_50);

    $plan = app(CalculateRefundPlan::class)->handle($user);

    expect($plan->maximumAmount)->toBe(200_00)
        ->and($plan->availableBalance)->toBe(200_00);
});

test('потолок ограничен доступным по платежам', function (): void {
    $user = User::factory()->create(['balance' => 900_00]);
    paidPayment(user: $user, amount: 500_00, providerFee: 17_50);

    $plan = app(CalculateRefundPlan::class)->handle($user);

    expect($plan->maximumAmount)->toBe(500_00);
});

test('действующее удержание уменьшает потолок', function (): void {
    $user = User::factory()->create(['balance' => 500_00]);
    $payment = paidPayment(user: $user, amount: 500_00, providerFee: 17_50);

    app(HoldFunds::class)->handle(
        user: $user,
        amount: 100_00,
        idempotencyKey: 'hold:test',
        subject: $payment,
    );

    $plan = app(CalculateRefundPlan::class)->handle($user->refresh());

    expect($plan->maximumAmount)->toBe(400_00);
});

test('подтверждённый возврат уменьшает доступное по платежу', function (): void {
    $user = User::factory()->create(['balance' => 900_00]);
    $payment = paidPayment(user: $user, amount: 500_00, providerFee: 17_50);

    PaymentRefund::factory()->succeeded()->create([
        'payment_id' => $payment->getKey(),
        'amount' => 200_00,
        'payout_amount' => 193_00,
        'fee_amount' => 7_00,
    ]);

    $plan = app(CalculateRefundPlan::class)->handle($user);

    expect($plan->maximumAmount)->toBe(300_00);
});

test('возврат в ожидании уменьшает доступное по платежу', function (): void {
    // Для провайдера возврат в ожидании свою часть платежа уже занял: больше
    // остатка по нему он не вернёт, сколько бы ни было на балансе.
    $user = User::factory()->create(['balance' => 900_00]);
    $payment = paidPayment(user: $user, amount: 500_00, providerFee: 17_50);

    PaymentRefund::factory()->create([
        'payment_id' => $payment->getKey(),
        'amount' => 200_00,
        'payout_amount' => 193_00,
        'fee_amount' => 7_00,
    ]);

    expect(app(CalculateRefundPlan::class)->handle($user)->maximumAmount)->toBe(300_00);
});

test('отменённый возврат доступное по платежу не уменьшает', function (): void {
    $user = User::factory()->create(['balance' => 900_00]);
    $payment = paidPayment(user: $user, amount: 500_00, providerFee: 17_50);

    PaymentRefund::factory()->canceled()->create([
        'payment_id' => $payment->getKey(),
        'amount' => 200_00,
        'payout_amount' => 193_00,
        'fee_amount' => 7_00,
    ]);

    expect(app(CalculateRefundPlan::class)->handle($user)->maximumAmount)->toBe(500_00);
});

test('раскладка не берёт платёж, занятый возвратом в ожидании, и переходит к следующему', function (): void {
    $user = User::factory()->create(['balance' => 900_00]);
    $newer = paidPayment(user: $user, amount: 500_00, providerFee: 17_50, paidAt: '2026-09-05 10:00:00');
    $older = paidPayment(user: $user, amount: 400_00, providerFee: 14_00, paidAt: '2026-09-01 10:00:00');

    PaymentRefund::factory()->create([
        'payment_id' => $newer->getKey(),
        'amount' => 100_00,
        'payout_amount' => 96_50,
        'fee_amount' => 3_50,
    ]);

    app(HoldFunds::class)->handle(
        user: $user,
        amount: 100_00,
        idempotencyKey: 'refund:pending:hold',
        subject: $newer,
    );

    $plan = app(CalculateRefundPlan::class)->handle(user: $user->refresh(), amount: 800_00);

    expect($plan->maximumAmount)->toBe(800_00)
        ->and($plan->allocations)->toHaveCount(2)
        ->and($plan->allocations[0]->paymentId)->toBe($newer->id)
        ->and($plan->allocations[0]->amount)->toBe(400_00)
        ->and($plan->allocations[1]->paymentId)->toBe($older->id)
        ->and($plan->allocations[1]->amount)->toBe(400_00);
});

test('возврат в ожидании второй записи и второго списания не создаёт', function (): void {
    $user = User::factory()->create(['balance' => 500_00]);
    $payment = paidPayment(user: $user, amount: 500_00, providerFee: 17_50);

    PaymentRefund::factory()->create([
        'payment_id' => $payment->getKey(),
        'amount' => 100_00,
        'payout_amount' => 96_50,
        'fee_amount' => 3_50,
    ]);

    app(HoldFunds::class)->handle(
        user: $user,
        amount: 100_00,
        idempotencyKey: 'refund:pending:hold',
        subject: $payment,
    );

    $plan = app(CalculateRefundPlan::class)->handle($user->refresh());

    expect(PaymentRefund::query()->count())->toBe(1)
        ->and($user->refresh()->balance)->toBe(500_00)
        ->and($plan->maximumAmount)->toBe(400_00);

    Http::assertNothingSent();
});

test('нулевой и отрицательный баланс возврата не дают', function (): void {
    $user = User::factory()->create(['balance' => 0]);
    paidPayment(user: $user, amount: 500_00, providerFee: 17_50);

    expect(app(CalculateRefundPlan::class)->handle($user)->maximumAmount)->toBe(0);

    $negative = User::factory()->create(['balance' => -100_00]);
    paidPayment(user: $negative, amount: 500_00, providerFee: 17_50);

    expect(app(CalculateRefundPlan::class)->handle($negative)->maximumAmount)->toBe(0);
});

test('комиссия доли считается от комиссии платежа с округлением вверх', function (): void {
    $user = User::factory()->create(['balance' => 500_00]);
    paidPayment(user: $user, amount: 500_00, providerFee: 17_50);

    $plan = app(CalculateRefundPlan::class)->handle(user: $user, amount: 100_00);

    expect($plan->allocations)->toHaveCount(1)
        ->and($plan->allocations[0]->amount)->toBe(100_00)
        ->and($plan->allocations[0]->feeAmount)->toBe(3_50)
        ->and($plan->allocations[0]->payoutAmount)->toBe(96_50)
        ->and($plan->amount)->toBe(100_00)
        ->and($plan->feeAmount)->toBe(3_50)
        ->and($plan->payoutAmount)->toBe(96_50);
});

test('комиссия доли округляется вверх до копейки', function (): void {
    $user = User::factory()->create(['balance' => 500_00]);
    paidPayment(user: $user, amount: 500_00, providerFee: 17_51);

    $plan = app(CalculateRefundPlan::class)->handle(user: $user, amount: 3_00);

    // 300 × 1751 ÷ 50000 = 10,506 копейки — округление вверх в нашу пользу.
    expect($plan->allocations[0]->feeAmount)->toBe(11)
        ->and($plan->allocations[0]->payoutAmount)->toBe(2_89);
});

test('сумма, не помещающаяся в один платёж, раскладывается от свежих к старым', function (): void {
    $user = User::factory()->create(['balance' => 900_00]);
    $older = paidPayment(user: $user, amount: 300_00, providerFee: 10_00, paidAt: '2026-09-01 10:00:00');
    $newer = paidPayment(user: $user, amount: 400_00, providerFee: 12_00, paidAt: '2026-09-05 10:00:00');

    $plan = app(CalculateRefundPlan::class)->handle(user: $user, amount: 500_00);

    expect($plan->allocations)->toHaveCount(2)
        ->and($plan->allocations[0]->paymentId)->toBe($newer->id)
        ->and($plan->allocations[0]->amount)->toBe(400_00)
        ->and($plan->allocations[1]->paymentId)->toBe($older->id)
        ->and($plan->allocations[1]->amount)->toBe(100_00)
        ->and($plan->amount)->toBe(500_00)
        ->and($plan->covers(500_00))->toBeTrue();
});

test('сумма сверх потолка раскладки не даёт, а достижим сам потолок', function (): void {
    $user = User::factory()->create(['balance' => 900_00]);
    paidPayment(user: $user, amount: 500_00, providerFee: 17_50);

    $plan = app(CalculateRefundPlan::class)->handle(user: $user, amount: 600_00);

    expect($plan->allocations)->toBeEmpty()
        ->and($plan->covers(600_00))->toBeFalse()
        ->and($plan->maximumAmount)->toBe(500_00)
        ->and($plan->reachableAmount(600_00))->toBe(500_00);
});

test('сумма с хвостом меньше минимальной раскладку не покрывает и называет достижимую', function (): void {
    $user = User::factory()->create(['balance' => 1_000_00]);
    paidPayment(user: $user, amount: 500_00, providerFee: 17_50, paidAt: '2026-09-05 10:00:00');
    paidPayment(user: $user, amount: 500_00, providerFee: 17_50, paidAt: '2026-09-01 10:00:00');

    $plan = app(CalculateRefundPlan::class)->handle(user: $user, amount: 500_50);

    // Хвост в 50 копеек даёт выплату 48 копеек — меньше минимальной суммы
    // возврата, поэтому доля не берётся, а покрытой остаётся ровно первая.
    expect($plan->maximumAmount)->toBe(1_000_00)
        ->and($plan->amount)->toBe(500_00)
        ->and($plan->covers(500_50))->toBeFalse()
        ->and($plan->reachableAmount(500_50))->toBe(500_00);
});

test('доля с выплатой меньше минимальной суммы возврата не берётся', function (): void {
    $user = User::factory()->create(['balance' => 900_00]);
    $small = paidPayment(user: $user, amount: 500_00, providerFee: 17_50, paidAt: '2026-09-05 10:00:00');
    $older = paidPayment(user: $user, amount: 300_00, providerFee: 10_00, paidAt: '2026-09-01 10:00:00');

    PaymentRefund::factory()->succeeded()->create([
        'payment_id' => $small->getKey(),
        'amount' => 499_50,
        'payout_amount' => 482_00,
        'fee_amount' => 17_50,
    ]);

    $plan = app(CalculateRefundPlan::class)->handle(user: $user, amount: 100_00);

    expect($plan->allocations)->toHaveCount(1)
        ->and($plan->allocations[0]->paymentId)->toBe($older->id)
        ->and($plan->allocations[0]->amount)->toBe(100_00);
});

test('названный потолок раскладывается целиком', function (): void {
    $user = User::factory()->create(['balance' => 600_00]);
    paidPayment(user: $user, amount: 500_00, providerFee: 17_50, paidAt: '2026-09-05 10:00:00');
    $partlyRefunded = paidPayment(user: $user, amount: 100_00, providerFee: 3_50, paidAt: '2026-09-01 10:00:00');

    // По этому платежу остаётся 50 копеек: выплата с такой доли меньше
    // минимальной суммы возврата, поэтому в потолок она попасть не должна.
    PaymentRefund::factory()->succeeded()->create([
        'payment_id' => $partlyRefunded->getKey(),
        'amount' => 99_50,
        'payout_amount' => 96_02,
        'fee_amount' => 3_48,
    ]);

    $plan = app(CalculateRefundPlan::class)->handle($user);

    expect($plan->maximumAmount)->toBe(500_00)
        ->and(app(CalculateRefundPlan::class)->handle(user: $user, amount: $plan->maximumAmount)->covers($plan->maximumAmount))
        ->toBeTrue();
});

test('платёж без сохранённой комиссии потолок не увеличивает', function (): void {
    $user = User::factory()->create(['balance' => 900_00]);
    paidPayment(user: $user, amount: 500_00, providerFee: null);

    $plan = app(CalculateRefundPlan::class)->handle($user);

    expect($plan->maximumAmount)->toBe(0);

    Http::assertNothingSent();
});

test('неоплаченный платёж потолок не увеличивает', function (): void {
    $user = User::factory()->create(['balance' => 900_00]);
    Payment::factory()->create([
        'user_id' => $user->getKey(),
        'amount' => 500_00,
        'provider_fee' => 17_50,
    ]);

    expect(app(CalculateRefundPlan::class)->handle($user)->maximumAmount)->toBe(0);
});

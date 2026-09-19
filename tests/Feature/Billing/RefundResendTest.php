<?php

declare(strict_types=1);

use App\Actions\Billing\CancelUnsentRefund;
use App\Actions\Billing\HoldFunds;
use App\Actions\Billing\ResendUnsentRefunds;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\RefundStatus;
use App\Models\BalanceOperation;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    Config::set('yookassa.shop_id', '123456');
    Config::set('yookassa.secret_key', 'test-secret');
    Config::set('yookassa.api_url', 'https://provider.test/v3');
    Config::set('yookassa.vat_code', 1);

    Http::preventStrayRequests();
});

/**
 * Возврат в ожидании, не дошедший до провайдера: идентификатора возврата у него
 * нет, а средства под него заморожены удержанием без срока.
 */
function unsentRefund(string $providerPaymentId = 'provider-payment-1'): PaymentRefund
{
    $user = User::factory()->create(['balance' => 500_00]);

    $payment = Payment::factory()->paid()->create([
        'user_id' => $user->getKey(),
        'amount' => 500_00,
        'provider_fee' => 17_50,
        'provider_payment_id' => $providerPaymentId,
    ]);

    $refund = PaymentRefund::factory()->unsent()->create([
        'payment_id' => $payment->getKey(),
        'amount' => 100_00,
        'payout_amount' => 96_50,
        'fee_amount' => 3_50,
    ]);

    app(HoldFunds::class)->handle(
        user: $user,
        amount: 100_00,
        idempotencyKey: $refund->idempotency_key.':hold',
        subject: $refund,
    );

    return $refund;
}

test('сторож досылает возврат тем же ключом идемпотентности', function (): void {
    Http::fake([
        'provider.test/v3/refunds' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'pending',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '96.50', 'currency' => 'RUB'],
        ]),
    ]);

    $refund = unsentRefund();

    $this->travel(11)->minutes();

    expect(app(ResendUnsentRefunds::class)->handle())->toBe(1)
        ->and($refund->refresh()->provider_refund_id)->toBe('provider-refund-1')
        ->and($refund->status)->toBe(RefundStatus::Pending);

    Http::assertSent(fn (Request $request): bool => $request->hasHeader(
        'Idempotence-Key',
        $refund->idempotency_key,
    ));
});

test('досланный возврат, исполненный провайдером сразу, доходит до баланса', function (): void {
    Http::fake([
        'provider.test/v3/refunds' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'succeeded',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '96.50', 'currency' => 'RUB'],
        ]),
    ]);

    $refund = unsentRefund();

    $this->travel(11)->minutes();

    app(ResendUnsentRefunds::class)->handle();

    expect($refund->refresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->payment->user->refresh()->balance)->toBe(400_00);
});

test('свежий возврат сторож не трогает: его отправляет своя задача', function (): void {
    $refund = unsentRefund();

    expect(app(ResendUnsentRefunds::class)->handle())->toBe(0)
        ->and($refund->refresh()->provider_refund_id)->toBeNull();

    Http::assertNothingSent();
});

test('дошедший до провайдера возврат сторож повторно не отправляет', function (): void {
    $user = User::factory()->create(['balance' => 500_00]);
    $payment = Payment::factory()->paid()->create(['user_id' => $user->getKey()]);
    PaymentRefund::factory()->create(['payment_id' => $payment->getKey()]);

    $this->travel(11)->minutes();

    expect(app(ResendUnsentRefunds::class)->handle())->toBe(0);

    Http::assertNothingSent();
});

test('недоступность провайдера зависший возврат отменой не закрывает', function (): void {
    Http::fake(['provider.test/v3/refunds' => Http::response(['type' => 'error'], 500)]);

    $refund = unsentRefund();

    $this->travel(11)->minutes();

    // Отмена вернула бы удержание, а возврат мог быть создан обрывом
    // предыдущей попытки: тогда деньги пользователю ушли бы, а баланс
    // остался прежним.
    expect(app(ResendUnsentRefunds::class)->handle())->toBe(0)
        ->and($refund->refresh()->status)->toBe(RefundStatus::Pending)
        ->and($refund->cancellation_reason)->toBeNull()
        ->and($refund->payment->user->refresh()->availableBalance())->toBe(400_00);

    $hold = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->firstOrFail();

    expect($hold->status)->toBe(BalanceOperationStatus::Active);
});

test('ошибка запроса при досылке возврат отменой не закрывает', function (): void {
    // Ошибка запроса о судьбе возврата ничего не говорит: «сумма больше
    // доступной к возврату» становится проходимой после отмены соседнего
    // возврата по тому же платежу, а права чинятся правкой ключа.
    Http::fake(['provider.test/v3/refunds' => Http::response(['type' => 'error'], 400)]);

    $refund = unsentRefund();

    $this->travel(11)->minutes();

    expect(app(ResendUnsentRefunds::class)->handle())->toBe(0)
        ->and($refund->refresh()->status)->toBe(RefundStatus::Pending)
        ->and($refund->cancellation_reason)->toBeNull()
        ->and($refund->provider_refund_id)->toBeNull()
        ->and($refund->payment->user->refresh()->availableBalance())->toBe(400_00);

    $hold = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->firstOrFail();

    expect($hold->status)->toBe(BalanceOperationStatus::Active);
});

test('вердикт ЮKassa «отменён» при досылке закрывает возврат её причиной', function (): void {
    // Отказ в возврате ЮKassa отдаёт ответом 200 с состоянием `canceled`
    // и причиной — только он и снимает удержание.
    Http::fake([
        'provider.test/v3/refunds' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'canceled',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '96.50', 'currency' => 'RUB'],
            'cancellation_details' => ['party' => 'yoo_money', 'reason' => 'insufficient_funds'],
        ]),
    ]);

    $refund = unsentRefund();

    $this->travel(11)->minutes();

    expect(app(ResendUnsentRefunds::class)->handle())->toBe(1)
        ->and($refund->refresh()->status)->toBe(RefundStatus::Canceled)
        ->and($refund->cancellation_reason)->toBe('insufficient_funds')
        ->and($refund->payment->user->refresh()->balance)->toBe(500_00)
        ->and($refund->payment->user->availableBalance())->toBe(500_00);

    $hold = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->firstOrFail();

    expect($hold->status)->toBe(BalanceOperationStatus::Closed);
});

test('возврат, висящий без отправки дольше порога, попадает в журнал предупреждением', function (): void {
    Http::fake(['provider.test/v3/refunds' => Http::response(['type' => 'error'], 500)]);

    $refund = unsentRefund();

    Log::spy();

    $this->travel(11)->minutes();

    app(ResendUnsentRefunds::class)->handle();

    Log::shouldNotHaveReceived('warning');

    $refund->created_at = now()->subHours(3);
    $refund->save();

    app(ResendUnsentRefunds::class)->handle();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message): bool => $message === 'Возврат дольше порога не доходит до провайдера.')
        ->once();

    expect($refund->refresh()->status)->toBe(RefundStatus::Pending);
});

test('предупреждение о не дошедшем до провайдера возврате пишется один раз', function (): void {
    // Сторож приходит каждые десять минут и видит тот же возврат: снять его
    // с ожидания может только администратор, поэтому без отметки о сообщённом
    // зависании одна запись писала бы предупреждение сутками.
    Http::fake(['provider.test/v3/refunds' => Http::response(['type' => 'error'], 500)]);

    $refund = unsentRefund();
    $refund->created_at = now()->subHours(3);
    $refund->save();

    Log::spy();

    app(ResendUnsentRefunds::class)->handle();
    app(ResendUnsentRefunds::class)->handle();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message): bool => $message === 'Возврат дольше порога не доходит до провайдера.')
        ->once();

    expect($refund->refresh()->status)->toBe(RefundStatus::Pending)
        ->and($refund->long_wait_reported_at)->not->toBeNull();
});

test('отмену возврата, который ЮKassa успела принять, отправка отыгрывает назад', function (): void {
    // Администратор снимает возврат с ожидания ровно в те секунды, когда сторож
    // повторяет запрос: по видимой ему картине возврат до ЮKassa не дошёл,
    // а на деле запрос уже в пути и будет принят.
    $refund = unsentRefund();

    Http::fake(function () use ($refund): PromiseInterface {
        app(CancelUnsentRefund::class)->handle($refund->id);

        return Http::response([
            'id' => 'provider-refund-1',
            'status' => 'succeeded',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '96.50', 'currency' => 'RUB'],
        ]);
    });

    Log::spy();

    $this->travel(11)->minutes();

    expect(app(ResendUnsentRefunds::class)->handle())->toBe(1)
        ->and($refund->refresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->cancellation_reason)->toBeNull()
        ->and($refund->provider_refund_id)->toBe('provider-refund-1')
        ->and($refund->payment->user->refresh()->balance)->toBe(400_00);

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => $message === 'Отмена возврата не сработала: запрос уже дошёл до провайдера.')
        ->once();
});

test('отменённый возврат, принятый ЮKassa в ожидание, снова ждёт исполнения без удержания', function (): void {
    $refund = unsentRefund();

    Http::fake(function () use ($refund): PromiseInterface {
        app(CancelUnsentRefund::class)->handle($refund->id);

        return Http::response([
            'id' => 'provider-refund-1',
            'status' => 'pending',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '96.50', 'currency' => 'RUB'],
        ]);
    });

    $this->travel(11)->minutes();

    expect(app(ResendUnsentRefunds::class)->handle())->toBe(1)
        ->and($refund->refresh()->status)->toBe(RefundStatus::Pending)
        ->and($refund->cancellation_reason)->toBeNull()
        ->and($refund->provider_refund_id)->toBe('provider-refund-1');

    // Замороженные средства заново не создаются: удержание вернулось на баланс
    // в момент отмены, и списание уведёт баланс в минус, когда досверка получит
    // подтверждение, — тот же исход, что и у возврата из кабинета ЮKassa.
    $hold = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->firstOrFail();

    expect($hold->status)->toBe(BalanceOperationStatus::Closed)
        ->and($refund->payment->user->refresh()->balance)->toBe(500_00)
        ->and($refund->payment->user->availableBalance())->toBe(500_00);
});

test('вердикт ЮKassa «отменён» оставляет снятый администратором возврат отменённым', function (): void {
    // Отыгрывать нечего: ЮKassa возврат не исполнит, и решение администратора
    // остаётся в силе вместе со своей причиной отмены.
    $refund = unsentRefund();

    Http::fake(function () use ($refund): PromiseInterface {
        app(CancelUnsentRefund::class)->handle($refund->id);

        return Http::response([
            'id' => 'provider-refund-1',
            'status' => 'canceled',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '96.50', 'currency' => 'RUB'],
            'cancellation_details' => ['party' => 'yoo_money', 'reason' => 'insufficient_funds'],
        ]);
    });

    $this->travel(11)->minutes();

    app(ResendUnsentRefunds::class)->handle();

    expect($refund->refresh()->status)->toBe(RefundStatus::Canceled)
        ->and($refund->cancellation_reason)->toBe(PaymentRefund::ADMINISTRATOR_CANCELLATION_REASON)
        ->and($refund->provider_refund_id)->toBe('provider-refund-1')
        ->and($refund->payment->user->refresh()->balance)->toBe(500_00)
        ->and($refund->payment->user->availableBalance())->toBe(500_00);
});

test('занятый идентификатор возврата не роняет обход сторожа', function (): void {
    // Идентификатор, названный ЮKassa, уже принадлежит другой записи. Обход
    // не должен прерываться: остальные неотправленные возвраты обязаны дойти
    // до провайдера в этом же прогоне, а не ждать следующего.
    Http::fake([
        'provider.test/v3/refunds' => Http::sequence()
            ->push([
                'id' => 'provider-refund-1',
                'status' => 'succeeded',
                'payment_id' => 'provider-payment-1',
                'amount' => ['value' => '96.50', 'currency' => 'RUB'],
            ])
            ->push([
                'id' => 'provider-refund-2',
                'status' => 'pending',
                'payment_id' => 'provider-payment-2',
                'amount' => ['value' => '96.50', 'currency' => 'RUB'],
            ]),
    ]);

    PaymentRefund::factory()->succeeded()->create(['provider_refund_id' => 'provider-refund-1']);

    $occupied = unsentRefund();
    $next = unsentRefund('provider-payment-2');

    Log::spy();

    $this->travel(11)->minutes();

    expect(app(ResendUnsentRefunds::class)->handle())->toBe(1)
        ->and($occupied->refresh()->status)->toBe(RefundStatus::Pending)
        ->and($occupied->provider_refund_id)->toBeNull()
        ->and($occupied->payment->user->refresh()->balance)->toBe(500_00)
        ->and($next->refresh()->provider_refund_id)->toBe('provider-refund-2')
        ->and($next->status)->toBe(RefundStatus::Pending);

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => $message === 'Возврат не отправлен: идентификатор возврата занят другой записью.')
        ->once();
});

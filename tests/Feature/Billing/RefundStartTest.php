<?php

declare(strict_types=1);

use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Billing\HoldFunds;
use App\Actions\Billing\ReconcilePendingRefunds;
use App\Actions\Billing\ResendUnsentRefunds;
use App\Actions\Billing\SendRefundToProvider;
use App\Actions\Billing\StartRefund;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\QueueName;
use App\Enums\RefundOrigin;
use App\Enums\RefundStatus;
use App\Models\BalanceOperation;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Lorisleiva\Actions\Decorators\JobDecorator;

beforeEach(function (): void {
    Config::set('yookassa.shop_id', '123456');
    Config::set('yookassa.secret_key', 'test-secret');
    Config::set('yookassa.api_url', 'https://provider.test/v3');
    Config::set('yookassa.vat_code', 1);

    // Расчёт потолка к провайдеру не обращается: наружу уходит только сам
    // запрос создания возврата.
    Http::preventStrayRequests();
});

/**
 * Ответ провайдера на создание возврата в заданном состоянии.
 *
 * @return array<string, mixed>
 */
function refundResponse(string $status, string $id = 'provider-refund-1'): array
{
    return [
        'id' => $id,
        'status' => $status,
        'payment_id' => 'provider-payment-1',
        'amount' => ['value' => '96.50', 'currency' => 'RUB'],
    ];
}

/**
 * Пользователь с балансом и одним оплаченным платежом с известной комиссией.
 */
function userWithPaidPayment(int $balance = 500_00, int $amount = 500_00, int $providerFee = 17_50): User
{
    $user = User::factory()->create(['balance' => $balance]);

    Payment::factory()->paid()->create([
        'user_id' => $user->getKey(),
        'amount' => $amount,
        'provider_fee' => $providerFee,
        'provider_payment_id' => 'provider-payment-1',
        'paid_at' => '2026-09-01 10:00:00',
    ]);

    return $user;
}

test('запуск заводит возврат в ожидании, замораживает средства и не двигает баланс', function (): void {
    Http::fake(['provider.test/v3/refunds' => Http::response(refundResponse('pending'))]);

    $user = userWithPaidPayment();
    $author = User::factory()->create();

    $result = app(StartRefund::class)->handle(
        user: $user,
        amount: 100_00,
        reason: 'Заявление пользователя',
        author: $author,
    );

    $refund = PaymentRefund::query()->firstOrFail();

    expect($result->isStarted)->toBeTrue()
        ->and($result->refundIds)->toBe([$refund->id])
        ->and($result->payoutAmount)->toBe(96_50)
        ->and($result->feeAmount)->toBe(3_50)
        ->and($refund->status)->toBe(RefundStatus::Pending)
        ->and($refund->origin)->toBe(RefundOrigin::Administration)
        ->and($refund->amount)->toBe(100_00)
        ->and($refund->payout_amount)->toBe(96_50)
        ->and($refund->fee_amount)->toBe(3_50)
        ->and($refund->author_id)->toBe($author->id)
        ->and($refund->reason)->toBe('Заявление пользователя')
        ->and($refund->provider_refund_id)->toBe('provider-refund-1')
        ->and($user->refresh()->balance)->toBe(500_00)
        ->and($user->availableBalance())->toBe(400_00);

    $hold = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->firstOrFail();

    expect($hold->status)->toBe(BalanceOperationStatus::Active)
        ->and($hold->amount)->toBe(100_00)
        ->and($hold->expires_at)->toBeNull()
        ->and($hold->subject_type)->toBe($refund->getMorphClass())
        ->and($hold->subject_id)->toBe($refund->id);
});

test('запрос возврата уходит с ключом возврата заголовком и выплатой без комиссии', function (): void {
    Http::fake(['provider.test/v3/refunds' => Http::response(refundResponse('pending'))]);

    $user = userWithPaidPayment();

    app(StartRefund::class)->handle(
        user: $user,
        amount: 100_00,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    $refund = PaymentRefund::query()->firstOrFail();

    Http::assertSent(function (Request $request) use ($refund, $user): bool {
        $body = $request->data();

        return $request->hasHeader('Idempotence-Key', $refund->idempotency_key)
            && $body['payment_id'] === 'provider-payment-1'
            && $body['amount']['value'] === '96.50'
            && $body['receipt']['customer']['email'] === $user->email
            && $body['receipt']['items'][0]['amount']['value'] === '96.50';
    });
});

test('исполненный сразу возврат закрывает удержание и списывает выплату с комиссией', function (): void {
    Http::fake(['provider.test/v3/refunds' => Http::response(refundResponse('succeeded'))]);

    $user = userWithPaidPayment();

    app(StartRefund::class)->handle(
        user: $user,
        amount: 100_00,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    $refund = PaymentRefund::query()->firstOrFail();

    expect($refund->status)->toBe(RefundStatus::Succeeded)
        ->and($user->refresh()->balance)->toBe(400_00)
        ->and($user->availableBalance())->toBe(400_00);

    $payout = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Refund)
        ->firstOrFail();
    $fee = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::RefundFee)
        ->firstOrFail();

    expect($payout->amount)->toBe(96_50)
        ->and($payout->subject_id)->toBe($refund->id)
        ->and($fee->amount)->toBe(3_50)
        ->and($fee->subject_id)->toBe($refund->id);
});

test('вердикт ЮKassa «отменён» закрывает возврат её причиной и возвращает удержание', function (): void {
    // Настоящий отказ в возврате — нехватка средств на счёте магазина — ЮKassa
    // отдаёт ответом 200 с состоянием `canceled` и причиной. Только он и даёт
    // право снять удержание: возврата у неё нет и не будет.
    Http::fake(['provider.test/v3/refunds' => Http::response(
        refundResponse('canceled') + ['cancellation_details' => ['reason' => 'insufficient_funds']],
    )]);

    $user = userWithPaidPayment();

    app(StartRefund::class)->handle(
        user: $user,
        amount: 100_00,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    $refund = PaymentRefund::query()->firstOrFail();

    expect($refund->status)->toBe(RefundStatus::Canceled)
        ->and($refund->provider_refund_id)->toBe('provider-refund-1')
        ->and($refund->cancellation_reason)->toBe('insufficient_funds')
        ->and($user->refresh()->balance)->toBe(500_00)
        ->and($user->availableBalance())->toBe(500_00);

    expect(BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::HoldRelease)
        ->count())->toBe(1);
});

test('ошибка запроса при создании возврата возврат не отменяет и удержание держит', function (int $status): void {
    // Исход такого запроса неизвестен: возврат мог быть создан, и отмена сняла
    // бы удержание по деньгам, которые пользователю уже ушли.
    Http::fake(['provider.test/v3/refunds' => Http::response(['type' => 'error'], $status)]);

    $user = userWithPaidPayment();

    app(StartRefund::class)->handle(
        user: $user,
        amount: 100_00,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    $refund = PaymentRefund::query()->firstOrFail();

    expect($refund->status)->toBe(RefundStatus::Pending)
        ->and($refund->cancellation_reason)->toBeNull()
        ->and($refund->provider_refund_id)->toBeNull()
        ->and($user->refresh()->balance)->toBe(500_00)
        ->and($user->availableBalance())->toBe(400_00);

    $hold = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->firstOrFail();

    expect($hold->status)->toBe(BalanceOperationStatus::Active);
})->with([400, 401, 403, 404, 429]);

test('разрыв соединения при создании возврата возврат не отменяет и удержание не возвращает', function (): void {
    // Оборвавшийся запрос мог быть принят: деньги могли уйти пользователю,
    // поэтому отмена и снятие удержания отдали бы их бесплатно.
    Http::fake(fn (): never => throw new ConnectionException('Соединение не установлено'));

    $user = userWithPaidPayment();

    app(StartRefund::class)->handle(
        user: $user,
        amount: 100_00,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    $refund = PaymentRefund::query()->firstOrFail();

    expect($refund->status)->toBe(RefundStatus::Pending)
        ->and($refund->cancellation_reason)->toBeNull()
        ->and($refund->provider_refund_id)->toBeNull()
        ->and($user->refresh()->balance)->toBe(500_00)
        ->and($user->availableBalance())->toBe(400_00);

    $hold = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->firstOrFail();

    expect($hold->status)->toBe(BalanceOperationStatus::Active);
});

test('ошибка на стороне провайдера возврат не отменяет и оставляет его сторожу досылки', function (): void {
    Http::fake([
        'provider.test/v3/refunds' => Http::sequence()
            ->push(['type' => 'error'], 502)
            ->push(refundResponse('pending')),
    ]);

    $user = userWithPaidPayment();

    app(StartRefund::class)->handle(
        user: $user,
        amount: 100_00,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    $refund = PaymentRefund::query()->firstOrFail();

    expect($refund->status)->toBe(RefundStatus::Pending)
        ->and($refund->provider_refund_id)->toBeNull()
        ->and($user->refresh()->availableBalance())->toBe(400_00);

    // Досылка поднимает его тем же ключом идемпотентности: по нему провайдер
    // вернёт уже созданный возврат, если оборвавшийся запрос был принят.
    $this->travel(11)->minutes();

    expect(app(ResendUnsentRefunds::class)->handle())->toBe(1)
        ->and($refund->refresh()->provider_refund_id)->toBe('provider-refund-1')
        ->and($refund->status)->toBe(RefundStatus::Pending);
});

test('отказ по одной доле не отменяет остальные возвраты цепочки', function (): void {
    Http::fake([
        'provider.test/v3/refunds' => Http::sequence()
            ->push(refundResponse('canceled') + ['cancellation_details' => ['reason' => 'insufficient_funds']])
            ->push(refundResponse(status: 'pending', id: 'provider-refund-2')),
    ]);

    $user = User::factory()->create(['balance' => 900_00]);
    $newer = Payment::factory()->paid()->create([
        'user_id' => $user->getKey(),
        'amount' => 400_00,
        'provider_fee' => 12_00,
        'provider_payment_id' => 'provider-payment-newer',
        'paid_at' => '2026-09-05 10:00:00',
    ]);
    $older = Payment::factory()->paid()->create([
        'user_id' => $user->getKey(),
        'amount' => 300_00,
        'provider_fee' => 10_00,
        'provider_payment_id' => 'provider-payment-older',
        'paid_at' => '2026-09-01 10:00:00',
    ]);

    app(StartRefund::class)->handle(
        user: $user,
        amount: 500_00,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    $refused = PaymentRefund::query()->where(column: 'payment_id', operator: '=', value: $newer->id)->firstOrFail();
    $accepted = PaymentRefund::query()->where(column: 'payment_id', operator: '=', value: $older->id)->firstOrFail();

    expect($refused->status)->toBe(RefundStatus::Canceled)
        ->and($refused->cancellation_reason)->toBe('insufficient_funds')
        ->and($accepted->status)->toBe(RefundStatus::Pending)
        ->and($user->refresh()->balance)->toBe(900_00)
        ->and($user->availableBalance())->toBe(800_00);
});

test('отправка возврата уходит задачей очереди, а не запросом администратора', function (): void {
    Queue::fake();

    $user = userWithPaidPayment();

    $result = app(StartRefund::class)->handle(
        user: $user,
        amount: 100_00,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    $refund = PaymentRefund::query()->firstOrFail();

    expect($result->isStarted)->toBeTrue()
        ->and($refund->status)->toBe(RefundStatus::Pending)
        ->and($refund->provider_refund_id)->toBeNull()
        ->and($user->refresh()->availableBalance())->toBe(400_00);

    SendRefundToProvider::assertPushedOn(QueueName::Default->value, 1, function (
        SendRefundToProvider $action,
        array $parameters,
        JobDecorator $job,
    ) use ($refund): bool {
        // Постановка ждёт коммита: задача читает возврат по идентификатору,
        // и начни она работу раньше, записи возвратов и удержаний ей не видны.
        return $parameters === [$refund->id] && $job->afterCommit === true;
    });

    Http::assertNothingSent();
});

test('погибшая задача отправки замороженных средств навсегда не оставляет', function (): void {
    // Задача поставлена, но воркер её не выполнил: обрыв на любом шаге даёт
    // возврат в ожидании без идентификатора у провайдера и с действующим
    // удержанием без срока.
    Http::fake(['provider.test/v3/refunds' => Http::response(refundResponse('pending'))]);
    Queue::fake();

    $user = userWithPaidPayment();

    app(StartRefund::class)->handle(
        user: $user,
        amount: 100_00,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    $refund = PaymentRefund::query()->firstOrFail();

    $this->travel(3)->days();

    // Досверка такой возврат не опрашивает — идентификатора у провайдера нет,
    // а закрытие просроченных удержаний его удержания не касается.
    expect(app(ReconcilePendingRefunds::class)->handle())->toBe(0)
        ->and(app(CloseExpiredHolds::class)->handle())->toBe(0)
        ->and($refund->refresh()->provider_refund_id)->toBeNull()
        ->and($user->refresh()->availableBalance())->toBe(400_00);

    // Поднимает его сторож досылки, повторяя создание тем же ключом.
    expect(app(ResendUnsentRefunds::class)->handle())->toBe(1)
        ->and($refund->refresh()->provider_refund_id)->toBe('provider-refund-1')
        ->and($refund->status)->toBe(RefundStatus::Pending);

    Http::assertSent(fn (Request $request): bool => $request->hasHeader(
        'Idempotence-Key',
        $refund->idempotency_key,
    ));
});

test('возврат не запускается, если средства заморозить не удалось', function (): void {
    $user = userWithPaidPayment();

    // Гонка: доступный остаток съедает запущенная генерация между расчётом
    // потолка и созданием удержания под возврат. Потолок уже посчитан,
    // а замораживать нечего.
    PaymentRefund::creating(function () use ($user): void {
        app(HoldFunds::class)->handle(
            user: $user,
            amount: 500_00,
            idempotencyKey: 'image-generation:hold:race',
        );
    });

    $result = app(StartRefund::class)->handle(
        user: $user,
        amount: 100_00,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    expect($result->isStarted)->toBeFalse()
        ->and(PaymentRefund::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0)
        ->and($user->refresh()->balance)->toBe(500_00);

    Http::assertNothingSent();
});

test('сумма сверх потолка возврат не запускает и называет потолок', function (): void {
    $user = userWithPaidPayment(balance: 200_00);

    $result = app(StartRefund::class)->handle(
        user: $user,
        amount: 300_00,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->reachableAmount)->toBe(200_00)
        ->and(PaymentRefund::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0);
});

test('сумма в пределах потолка, но без целой раскладки, называет достижимую сумму', function (): void {
    $user = User::factory()->create(['balance' => 1_000_00]);

    foreach (['2026-09-05 10:00:00', '2026-09-01 10:00:00'] as $paidAt) {
        Payment::factory()->paid()->create([
            'user_id' => $user->getKey(),
            'amount' => 500_00,
            'provider_fee' => 17_50,
            'provider_payment_id' => 'provider-payment-'.$paidAt,
            'paid_at' => $paidAt,
        ]);
    }

    // Хвост в 50 копеек даёт выплату 48 копеек — меньше минимальной суммы
    // возврата, поэтому доля не берётся и 500,50 ₽ не раскладываются целиком.
    $result = app(StartRefund::class)->handle(
        user: $user,
        amount: 500_50,
        reason: 'Заявление пользователя',
        author: User::factory()->create(),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->reachableAmount)->toBe(500_00)
        ->and(PaymentRefund::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0);

    Http::assertNothingSent();
});

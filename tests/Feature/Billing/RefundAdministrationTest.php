<?php

declare(strict_types=1);

use App\Actions\Billing\CancelUnsentRefund;
use App\Actions\Billing\HoldFunds;
use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\Permission;
use App\Enums\RefundOrigin;
use App\Enums\RefundStatus;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\RelationManagers\PaymentRefundsRelationManager;
use App\Livewire\App\Transactions;
use App\Models\BalanceOperation;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();

    Config::set('yookassa.shop_id', '123456');
    Config::set('yookassa.secret_key', 'test-secret');
    Config::set('yookassa.api_url', 'https://provider.test/v3');
    Config::set('yookassa.vat_code', 1);

    Http::preventStrayRequests();
    Http::fake([
        'provider.test/v3/payments/*' => Http::response([
            'id' => 'provider-payment-1',
            'status' => 'succeeded',
            'amount' => ['value' => '500.00', 'currency' => 'RUB'],
            'income_amount' => ['value' => '482.50', 'currency' => 'RUB'],
            'refunded_amount' => ['value' => '0.00', 'currency' => 'RUB'],
        ]),
        'provider.test/v3/refunds' => Http::response([
            'id' => 'provider-refund-1',
            'status' => 'succeeded',
            'payment_id' => 'provider-payment-1',
            'amount' => ['value' => '96.50', 'currency' => 'RUB'],
        ]),
    ]);
});

/**
 * Пользователь с оплаченным платежом, которому есть что возвращать.
 */
function refundableAccount(int $balance = 500_00): User
{
    $account = User::factory()->create(['balance' => $balance]);

    Payment::factory()->paid()->create([
        'user_id' => $account->getKey(),
        'amount' => 500_00,
        'provider_fee' => 17_50,
        'provider_payment_id' => 'provider-payment-1',
    ]);

    return $account;
}

/**
 * Возврат аккаунта, застрявший в ожидании без пути к разрешению: запрос
 * до ЮKassa не дошёл, а средства под него заморожены удержанием без срока.
 */
function stuckRefund(User $account): PaymentRefund
{
    $refund = PaymentRefund::factory()->unsent()->create([
        'payment_id' => $account->payments()->firstOrFail()->getKey(),
        'amount' => 100_00,
        'payout_amount' => 96_50,
        'fee_amount' => 3_50,
    ]);

    app(HoldFunds::class)->handle(
        user: $account,
        amount: 100_00,
        idempotencyKey: $refund->idempotency_key.':hold',
        subject: $refund,
    );

    return $refund;
}

test('администратор возвращает средства из карточки пользователя', function (): void {
    $this->actingAs(administrator());
    $account = refundableAccount();

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->callAction('refundBalance', ['amount' => '100', 'reason' => 'Заявление пользователя'])
        ->assertHasNoActionErrors();

    $refund = PaymentRefund::query()->firstOrFail();

    expect($refund->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->origin)->toBe(RefundOrigin::Administration)
        ->and($refund->amount)->toBe(100_00)
        ->and($refund->payout_amount)->toBe(96_50)
        ->and($refund->fee_amount)->toBe(3_50)
        ->and($refund->reason)->toBe('Заявление пользователя')
        ->and($account->refresh()->balance)->toBe(400_00);
});

test('сумма сверх потолка возврат не запускает', function (): void {
    $this->actingAs(administrator());
    $account = refundableAccount(balance: 200_00);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->callAction('refundBalance', ['amount' => '300', 'reason' => 'Заявление пользователя']);

    expect(PaymentRefund::query()->count())->toBe(0)
        ->and($account->refresh()->balance)->toBe(200_00);
});

test('возврат без причины не запускается', function (): void {
    $this->actingAs(administrator());
    $account = refundableAccount();

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->callAction('refundBalance', ['amount' => '100', 'reason' => ''])
        ->assertHasActionErrors(['reason' => 'required']);

    expect(PaymentRefund::query()->count())->toBe(0)
        ->and($account->refresh()->balance)->toBe(500_00);
});

test('действие возврата закрыто отдельным правом', function (): void {
    $account = refundableAccount();

    $withoutRefund = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersView,
        Permission::UsersUpdate,
    );

    $this->actingAs($withoutRefund);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->assertActionHidden('refundBalance');

    $withRefund = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersView,
        Permission::UsersUpdate,
        Permission::UsersRefund,
    );

    $this->actingAs($withRefund);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->assertActionVisible('refundBalance');
});

test('администратор снимает с ожидания возврат, не дошедший до ЮKassa', function (): void {
    // Без этого выхода возврат, который не пройдёт никогда, держал бы удержание
    // бессрочно: отмену по ответу провайдера приложение больше не ставит,
    // а срока у такого удержания нет.
    $this->actingAs(administrator());
    $account = refundableAccount();
    $refund = stuckRefund($account);

    expect($account->refresh()->availableBalance())->toBe(400_00);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->callAction('cancelUnsentRefund', ['refund' => $refund->id])
        ->assertHasNoActionErrors();

    expect($refund->refresh()->status)->toBe(RefundStatus::Canceled)
        ->and($refund->cancellation_reason)->toBe(PaymentRefund::ADMINISTRATOR_CANCELLATION_REASON)
        ->and($account->refresh()->balance)->toBe(500_00)
        ->and($account->availableBalance())->toBe(500_00);

    $hold = BalanceOperation::query()
        ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
        ->firstOrFail();

    expect($hold->status)->toBe(BalanceOperationStatus::Closed);
});

test('отмена застрявшего возврата закрыта тем же правом возврата средств', function (): void {
    $account = refundableAccount();
    stuckRefund($account);

    $withoutRefund = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersView,
        Permission::UsersUpdate,
    );

    $this->actingAs($withoutRefund);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->assertActionHidden('cancelUnsentRefund');

    $withRefund = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersView,
        Permission::UsersUpdate,
        Permission::UsersRefund,
    );

    $this->actingAs($withRefund);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->assertActionVisible('cancelUnsentRefund');
});

test('возврат, дошедший до ЮKassa, администратор отменить не может', function (): void {
    // Судьбу такого возврата решает досверка: он мог быть исполнен, и снятое
    // удержание означало бы, что деньги пользователю ушли даром.
    $this->actingAs(administrator());
    $account = refundableAccount();

    $sent = PaymentRefund::factory()->create([
        'payment_id' => $account->payments()->firstOrFail()->getKey(),
        'amount' => 100_00,
        'payout_amount' => 96_50,
        'fee_amount' => 3_50,
    ]);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->assertActionHidden('cancelUnsentRefund');

    expect(app(CancelUnsentRefund::class)->handle($sent->id))->toBeFalse()
        ->and($sent->refresh()->status)->toBe(RefundStatus::Pending)
        ->and($sent->cancellation_reason)->toBeNull();
});

test('возвраты пользователя видны в его карточке', function (): void {
    $this->actingAs(administrator());
    $account = refundableAccount();
    $payment = $account->payments()->firstOrFail();

    $mine = PaymentRefund::factory()->succeeded()->create(['payment_id' => $payment->getKey()]);
    $foreign = PaymentRefund::factory()->succeeded()->create();

    Livewire::test(PaymentRefundsRelationManager::class, [
        'ownerRecord' => $account->refresh(),
        'pageClass' => EditUser::class,
    ])
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$foreign]);
});

test('в истории пользователя видны возврат и удержанная комиссия, а удержание нет', function (): void {
    $account = refundableAccount();
    $payment = $account->payments()->firstOrFail();
    $refund = PaymentRefund::factory()->succeeded()->create([
        'payment_id' => $payment->getKey(),
        'amount' => 100_00,
        'payout_amount' => 96_50,
        'fee_amount' => 3_50,
    ]);

    BalanceOperation::factory()->for($account)->create([
        'type' => BalanceOperationType::Refund,
        'direction' => BalanceOperationDirection::Minus,
        'amount' => 96_50,
        'subject_type' => $refund->getMorphClass(),
        'subject_id' => $refund->id,
    ]);
    BalanceOperation::factory()->for($account)->create([
        'type' => BalanceOperationType::RefundFee,
        'direction' => BalanceOperationDirection::Minus,
        'amount' => 3_50,
        'subject_type' => $refund->getMorphClass(),
        'subject_id' => $refund->id,
    ]);
    BalanceOperation::factory()->for($account)->activeHold(100_00)->create();
    BalanceOperation::factory()->for($account)->create([
        'type' => BalanceOperationType::HoldRelease,
        'amount' => 100_00,
    ]);

    $this->actingAs($account);

    Livewire::test(Transactions::class)
        ->assertSeeText('Возврат')
        ->assertSeeText('Комиссия ЮKassa за приём платежа')
        ->assertSeeText('−96,50 ₽')
        ->assertSeeText('−3,50 ₽')
        ->assertDontSeeText('Удержание')
        ->assertDontSeeText('Возврат удержания');
});

test('в карточке платежа видны его комиссия и возвраты, а раздел остаётся только для чтения', function (): void {
    $payment = Payment::factory()->paid()->create([
        'amount' => 500_00,
        'provider_fee' => 17_50,
        'provider_payment_id' => 'provider-payment-1',
    ]);

    PaymentRefund::factory()->succeeded()->create([
        'payment_id' => $payment->getKey(),
        'amount' => 100_00,
        'payout_amount' => 96_50,
        'fee_amount' => 3_50,
    ]);

    $viewer = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::PaymentsViewAny,
        Permission::PaymentsView,
    );

    $this->actingAs($viewer);

    Livewire::actingAs($viewer)
        ->test(ListPayments::class)
        ->assertSeeText('17,50 ₽')
        ->mountAction(TestAction::make('view')->table($payment))
        ->assertActionMounted(TestAction::make('view')->table($payment));

    expect($payment->refunds()->count())->toBe(1)
        ->and($viewer->can('create', Payment::class))->toBeFalse()
        ->and($viewer->can('update', $payment))->toBeFalse()
        ->and($viewer->can('delete', $payment))->toBeFalse();
});

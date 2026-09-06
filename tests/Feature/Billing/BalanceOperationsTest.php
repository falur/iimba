<?php

declare(strict_types=1);

use App\Actions\Billing\AdjustBalance;
use App\Actions\Billing\ChargeFunds;
use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Billing\HoldFunds;
use App\Actions\Billing\ReleaseHold;
use App\Actions\Billing\SettleHold;
use App\Data\Billing\BalanceAdjustmentData;
use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Models\BalanceOperation;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Аккаунт с пополненным балансом: пополнение проведено журналом.
 */
function userWithBalance(int $balance): User
{
    $user = User::factory()->create(['balance' => $balance]);

    BalanceOperation::factory()->create([
        'user_id' => $user->getKey(),
        'amount' => $balance,
    ]);

    return $user;
}

test('удержание уменьшает доступный баланс, не трогая сам баланс', function (): void {
    $user = userWithBalance(500_00);

    $result = app(HoldFunds::class)->handle($user, 100_00, 'chat:1:hold', now()->addMinutes(15));

    $user->refresh();

    expect($result->isHeld)->toBeTrue()
        ->and($result->operationId)->not->toBeNull()
        ->and($user->balance)->toBe(500_00)
        ->and($user->availableBalance())->toBe(400_00);

    $hold = BalanceOperation::query()->findOrFail($result->operationId);

    expect($hold->type)->toBe(BalanceOperationType::Hold)
        ->and($hold->direction)->toBe(BalanceOperationDirection::Minus)
        ->and($hold->status)->toBe(BalanceOperationStatus::Active)
        ->and($hold->isActiveHold())->toBeTrue()
        ->and($hold->expires_at)->not->toBeNull();
});

test('нехватка доступного баланса не создаёт удержание и сообщает недостачу', function (): void {
    $user = userWithBalance(50_00);

    $result = app(HoldFunds::class)->handle($user, 120_00, 'chat:2:hold', now()->addMinutes(15));

    expect($result->isHeld)->toBeFalse()
        ->and($result->shortfallAmount)->toBe(70_00)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Hold)->count())->toBe(0);
});

test('действующее удержание учитывается при следующей проверке средств', function (): void {
    $user = userWithBalance(100_00);

    app(HoldFunds::class)->handle($user, 90_00, 'chat:3:hold', now()->addMinutes(15));
    $second = app(HoldFunds::class)->handle($user, 20_00, 'chat:4:hold', now()->addMinutes(15));

    expect($second->isHeld)->toBeFalse()
        ->and($second->shortfallAmount)->toBe(10_00);
});

test('повторное удержание с тем же ключом идемпотентности не создаёт вторую запись', function (): void {
    $user = userWithBalance(500_00);

    $first = app(HoldFunds::class)->handle($user, 100_00, 'chat:5:hold', now()->addMinutes(15));
    $repeat = app(HoldFunds::class)->handle($user, 100_00, 'chat:5:hold', now()->addMinutes(15));

    expect($repeat->operationId)->toBe($first->operationId)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Hold)->count())->toBe(1)
        ->and($user->refresh()->availableBalance())->toBe(400_00);
});

test('закрытие удержания одной транзакцией возвращает удержание и списывает факт', function (): void {
    $user = userWithBalance(500_00);
    $held = app(HoldFunds::class)->handle($user, 100_00, 'chat:6:hold', now()->addMinutes(15));
    $hold = BalanceOperation::query()->findOrFail($held->operationId);

    app(SettleHold::class)->handle($user, $hold, 42_00, 21_00, 'chat:6:settle');

    $user->refresh();
    $hold->refresh();

    expect($hold->status)->toBe(BalanceOperationStatus::Closed)
        ->and($hold->closed_at)->not->toBeNull()
        ->and($user->balance)->toBe(458_00)
        ->and($user->availableBalance())->toBe(458_00);

    $charge = BalanceOperation::query()->where('type', BalanceOperationType::Charge)->firstOrFail();

    expect($charge->amount)->toBe(42_00)
        ->and($charge->provider_cost)->toBe(21_00)
        ->and($charge->direction)->toBe(BalanceOperationDirection::Minus)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::HoldRelease)->count())->toBe(1);
});

test('повторное закрытие с тем же ключом не списывает деньги дважды', function (): void {
    $user = userWithBalance(500_00);
    $held = app(HoldFunds::class)->handle($user, 100_00, 'chat:7:hold', now()->addMinutes(15));
    $hold = BalanceOperation::query()->findOrFail($held->operationId);

    app(SettleHold::class)->handle($user, $hold, 42_00, 21_00, 'chat:7:settle');
    app(SettleHold::class)->handle($user, $hold, 42_00, 21_00, 'chat:7:settle');

    expect($user->refresh()->balance)->toBe(458_00)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(1)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::HoldRelease)->count())->toBe(1);
});

test('факт выше удержания уводит баланс в минус', function (): void {
    $user = userWithBalance(100_00);
    $held = app(HoldFunds::class)->handle($user, 100_00, 'chat:8:hold', now()->addMinutes(15));
    $hold = BalanceOperation::query()->findOrFail($held->operationId);

    app(SettleHold::class)->handle($user, $hold, 150_00, 75_00, 'chat:8:settle');

    expect($user->refresh()->balance)->toBe(-50_00)
        ->and($user->availableBalance())->toBe(-50_00);
});

test('сбой операции возвращает удержание целиком и не списывает', function (): void {
    $user = userWithBalance(300_00);
    $held = app(HoldFunds::class)->handle($user, 100_00, 'chat:9:hold', now()->addMinutes(15));
    $hold = BalanceOperation::query()->findOrFail($held->operationId);

    app(ReleaseHold::class)->handle($hold, 'chat:9:release');

    $user->refresh();

    expect($user->balance)->toBe(300_00)
        ->and($user->availableBalance())->toBe(300_00)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(0)
        ->and($hold->refresh()->status)->toBe(BalanceOperationStatus::Closed);
});

test('удержание с истёкшим сроком закрывается фоновой операцией', function (): void {
    $user = userWithBalance(300_00);

    $expired = BalanceOperation::factory()->expiredHold(100_00)->create(['user_id' => $user->getKey()]);
    $active = BalanceOperation::factory()->activeHold(50_00)->create(['user_id' => $user->getKey()]);

    expect($user->availableBalance())->toBe(150_00);

    $closed = app(CloseExpiredHolds::class)->handle();

    expect($closed)->toBe(1)
        ->and($expired->refresh()->status)->toBe(BalanceOperationStatus::Closed)
        ->and($active->refresh()->status)->toBe(BalanceOperationStatus::Active)
        ->and($user->refresh()->availableBalance())->toBe(250_00)
        ->and($user->balance)->toBe(300_00);
});

test('результат после автозакрытия списывается без нового удержания', function (): void {
    $user = userWithBalance(300_00);
    $expired = BalanceOperation::factory()->expiredHold(100_00)->create(['user_id' => $user->getKey()]);

    app(CloseExpiredHolds::class)->handle();

    app(ChargeFunds::class)->handle($user, 30_00, 15_00, 'chat:10:charge');

    $user->refresh();

    expect($user->balance)->toBe(270_00)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Hold)->where('status', BalanceOperationStatus::Active)->count())->toBe(0)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(1);
});

test('повторное закрытие просроченных удержаний ничего не меняет', function (): void {
    $user = userWithBalance(300_00);
    BalanceOperation::factory()->expiredHold(100_00)->create(['user_id' => $user->getKey()]);

    app(CloseExpiredHolds::class)->handle();
    $second = app(CloseExpiredHolds::class)->handle();

    expect($second)->toBe(0)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::HoldRelease)->count())->toBe(1);
});

test('корректировка администратора двигает баланс в обе стороны и хранит автора с причиной', function (): void {
    $user = userWithBalance(100_00);
    $administrator = User::factory()->create();

    app(AdjustBalance::class)->handle($user, $administrator, new BalanceAdjustmentData(
        amount: 50_00,
        direction: BalanceOperationDirection::Plus,
        reason: 'Компенсация сбоя',
    ));

    expect($user->refresh()->balance)->toBe(150_00);

    app(AdjustBalance::class)->handle($user, $administrator, new BalanceAdjustmentData(
        amount: 70_00,
        direction: BalanceOperationDirection::Minus,
        reason: 'Возврат ошибочного начисления',
    ));

    $user->refresh();
    $adjustments = BalanceOperation::query()->where('type', BalanceOperationType::Adjustment)->orderBy('id')->get();

    expect($user->balance)->toBe(80_00)
        ->and($adjustments)->toHaveCount(2)
        ->and($adjustments[0]->author_id)->toBe($administrator->getKey())
        ->and($adjustments[0]->reason)->toBe('Компенсация сбоя')
        ->and($adjustments[1]->direction)->toBe(BalanceOperationDirection::Minus);
});

test('корректировка без причины не проходит проверку данных', function (): void {
    expect(fn () => BalanceAdjustmentData::validateAndCreate([
        'amount' => 100,
        'direction' => BalanceOperationDirection::Plus->value,
        'reason' => '',
    ]))->toThrow(ValidationException::class);

    expect(fn () => BalanceAdjustmentData::validateAndCreate([
        'amount' => 0,
        'direction' => BalanceOperationDirection::Plus->value,
        'reason' => 'Причина указана',
    ]))->toThrow(ValidationException::class);
});

test('баланс сходится с суммой операций журнала', function (): void {
    $user = userWithBalance(200_00);
    $administrator = User::factory()->create();

    $held = app(HoldFunds::class)->handle($user, 100_00, 'chat:11:hold', now()->addMinutes(15));
    app(SettleHold::class)->handle(
        $user,
        BalanceOperation::query()->findOrFail($held->operationId),
        30_00,
        15_00,
        'chat:11:settle',
    );
    app(AdjustBalance::class)->handle($user, $administrator, new BalanceAdjustmentData(
        amount: 10_00,
        direction: BalanceOperationDirection::Minus,
        reason: 'Ошибочное начисление',
    ));

    $journalTotal = $user->balanceOperations()
        ->get()
        ->filter(fn (BalanceOperation $operation): bool => $operation->type->movesBalance())
        ->sum(fn (BalanceOperation $operation): int => $operation->signedAmount());

    expect($user->refresh()->balance)->toBe(160_00)
        ->and($journalTotal)->toBe(160_00);
});

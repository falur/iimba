<?php

declare(strict_types=1);

use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationType;
use App\Enums\Permission;
use App\Filament\Resources\BalanceOperations\BalanceOperationResource;
use App\Filament\Resources\BalanceOperations\Pages\ListBalanceOperations;
use App\Filament\Resources\BalanceOperations\Widgets\BalanceOperationsStats;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\RelationManagers\BalanceOperationsRelationManager;
use App\Models\BalanceOperation;
use App\Models\User;
use App\Support\Money;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();
});

test('раздел журнала открывается администратору', function (): void {
    $this->actingAs(administrator())
        ->get(BalanceOperationResource::getUrl('index'))
        ->assertOk();

    expect(BalanceOperationResource::canAccess())->toBeTrue();
});

test('раздел журнала закрыт от аккаунта без права просмотра', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($user);

    expect(BalanceOperationResource::canAccess())->toBeFalse();

    $this->get(BalanceOperationResource::getUrl('index'))->assertForbidden();
});

test('записи журнала не создаются, не редактируются и не удаляются', function (): void {
    $administrator = administrator();
    $operation = BalanceOperation::factory()->create();

    $this->actingAs($administrator);

    expect($administrator->can('create', BalanceOperation::class))->toBeFalse()
        ->and($administrator->can('update', $operation))->toBeFalse()
        ->and($administrator->can('delete', $operation))->toBeFalse()
        ->and(array_keys(BalanceOperationResource::getPages()))->toBe(['index']);
});

test('журнал фильтруется по пользователю, виду и периоду', function (): void {
    $this->actingAs(administrator());

    $user = User::factory()->create();
    $other = User::factory()->create();

    $topUp = BalanceOperation::factory()->create(['user_id' => $user->getKey()]);
    $charge = BalanceOperation::factory()->charge(50_00, 25_00)->create(['user_id' => $user->getKey()]);
    $foreign = BalanceOperation::factory()->create(['user_id' => $other->getKey()]);
    $old = BalanceOperation::factory()->create([
        'user_id' => $user->getKey(),
        'created_at' => now()->subMonth(),
    ]);

    Livewire::test(ListBalanceOperations::class)
        ->filterTable('user_id', $user->getKey())
        ->assertCanSeeTableRecords([$topUp, $charge, $old])
        ->assertCanNotSeeTableRecords([$foreign])
        ->filterTable('type', BalanceOperationType::Charge->value)
        ->assertCanSeeTableRecords([$charge])
        ->assertCanNotSeeTableRecords([$topUp]);

    Livewire::test(ListBalanceOperations::class)
        ->filterTable('period', ['from' => now()->subWeek()->toDateString()])
        ->assertCanSeeTableRecords([$topUp, $charge])
        ->assertCanNotSeeTableRecords([$old]);
});

test('администратор корректирует баланс из карточки пользователя', function (): void {
    $administrator = administrator();
    $account = User::factory()->create(['balance' => 100_00]);

    $this->actingAs($administrator);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->mountAction('adjustBalance')
        ->setActionData([
            'direction' => BalanceOperationDirection::Plus->value,
            'amount' => '250,50',
            'reason' => 'Компенсация сбоя',
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $account->refresh();
    $adjustment = BalanceOperation::query()->where('type', BalanceOperationType::Adjustment)->firstOrFail();

    expect($account->balance)->toBe(350_50)
        ->and($adjustment->amount)->toBe(250_50)
        ->and($adjustment->author_id)->toBe($administrator->getKey())
        ->and($adjustment->reason)->toBe('Компенсация сбоя');
});

test('корректировка без причины и с нечисловой суммой не сохраняется', function (): void {
    $this->actingAs(administrator());
    $account = User::factory()->create(['balance' => 100_00]);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->mountAction('adjustBalance')
        ->setActionData([
            'direction' => BalanceOperationDirection::Minus->value,
            'amount' => '50',
            'reason' => '',
        ])
        ->callMountedAction()
        ->assertHasActionErrors(['reason']);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->mountAction('adjustBalance')
        ->setActionData([
            'direction' => BalanceOperationDirection::Minus->value,
            'amount' => 'много',
            'reason' => 'Причина указана',
        ])
        ->callMountedAction()
        ->assertHasActionErrors(['amount']);

    expect($account->refresh()->balance)->toBe(100_00)
        ->and(BalanceOperation::query()->count())->toBe(0);
});

test('без права изменения пользователя карточка и корректировка недоступны', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersView,
    );
    $account = User::factory()->create(['balance' => 100_00]);

    $this->actingAs($user);

    expect($user->can('update', $account))->toBeFalse();

    $this->get(EditUser::getUrl(['record' => $account->getKey()]))->assertForbidden();
});

test('баланс и доступный остаток видны в списке и карточке пользователя', function (): void {
    $this->actingAs(administrator());

    $account = User::factory()->create(['balance' => 300_00]);
    BalanceOperation::factory()->activeHold(100_00)->create(['user_id' => $account->getKey()]);

    expect($account->availableBalance())->toBe(200_00);

    Livewire::test(ListUsers::class)
        ->assertTableColumnFormattedStateSet('balance', Money::format(300_00), $account);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->assertSchemaStateSet([
            'balance' => sprintf('%s (доступно %s)', Money::format(300_00), Money::format(200_00)),
        ]);
});

test('история операций в карточке пользователя открыта по праву просмотра журнала', function (): void {
    $account = User::factory()->create();
    BalanceOperation::factory()->create(['user_id' => $account->getKey()]);

    $withJournal = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersView,
        Permission::UsersUpdate,
        Permission::BalanceOperationsViewAny,
    );

    $this->actingAs($withJournal);

    expect(BalanceOperationsRelationManager::canViewForRecord($account, EditUser::class))->toBeTrue();

    $this->get(EditUser::getUrl(['record' => $account->getKey()]))->assertOk();
});

test('история операций скрыта от аккаунта без права просмотра журнала', function (): void {
    $account = User::factory()->create();
    BalanceOperation::factory()->create(['user_id' => $account->getKey()]);

    $withoutJournal = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersView,
        Permission::UsersUpdate,
    );

    $this->actingAs($withoutJournal);

    expect(BalanceOperationsRelationManager::canViewForRecord($account, EditUser::class))->toBeFalse();
});

test('графики показывают суммы за 30 дней и знак корректировок', function (): void {
    $this->travelTo(now()->setDate(2026, 9, 7)->startOfDay());
    $this->actingAs(administrator());
    BalanceOperation::factory()->create(['amount' => 12345]);
    BalanceOperation::factory()->charge(4567, 2000)->create();
    BalanceOperation::factory()->create(['type' => BalanceOperationType::Adjustment, 'amount' => 1000]);
    BalanceOperation::factory()->create([
        'type' => BalanceOperationType::Adjustment,
        'direction' => BalanceOperationDirection::Minus,
        'amount' => 1500,
    ]);
    BalanceOperation::factory()->create(['amount' => 99999, 'created_at' => now()->subDays(30)]);
    BalanceOperation::factory()->create(['amount' => 99999, 'created_at' => now()->addDay()]);

    Livewire::test(ListBalanceOperations::class)
        ->assertSeeLivewire(BalanceOperationsStats::class);
    Livewire::test(BalanceOperationsStats::class)
        ->assertSee('123,45 ₽')->assertSee('45,67 ₽')->assertSee('−5,00 ₽');
});

test('пустые графики показывают нули и недоступны без права журнала', function (): void {
    $this->actingAs(administrator());
    Livewire::test(BalanceOperationsStats::class)
        ->assertSee('0,00 ₽');
    $this->actingAs(givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess));
    expect(BalanceOperationsStats::canView())->toBeFalse();
});

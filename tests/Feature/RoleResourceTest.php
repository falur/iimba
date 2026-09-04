<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();
});

test('раздел ролей открывается администратору', function (): void {
    $this->actingAs(administrator())
        ->get(RoleResource::getUrl('index'))
        ->assertOk();
});

test('раздел ролей скрыт от аккаунта без права', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
    );

    $this->actingAs($user);

    expect(RoleResource::canAccess())->toBeFalse();

    $this->get(RoleResource::getUrl('index'))->assertForbidden();
});

test('список показывает число прав и число обладателей', function (): void {
    $administrator = administrator();
    $role = Role::factory()->create(['name' => 'Поддержка']);
    $role->givePermissionTo([Permission::UsersViewAny->value, Permission::UsersView->value]);
    User::factory()->create()->assignRole($role);

    $this->actingAs($administrator);

    Livewire::test(ListRoles::class)
        ->assertCanSeeTableRecords([$role])
        ->assertTableColumnStateSet('permissions_count', 2, $role)
        ->assertTableColumnStateSet('users_count', 1, $role);
});

test('обычная роль создаётся и получает права', function (): void {
    $this->actingAs(administrator());

    Livewire::test(CreateRole::class)
        ->fillForm([
            'name' => 'Модератор',
            'permissions' => [
                permissionId(Permission::UsersViewAny),
                permissionId(Permission::UsersView),
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $role = Role::query()->where('name', 'Модератор')->firstOrFail();

    expect($role->permissions)->toHaveCount(2)
        ->and($role->hasPermissionTo(Permission::UsersViewAny->value))->toBeTrue();
});

test('обычная роль переименовывается и удаляется', function (): void {
    $this->actingAs(administrator());
    $role = Role::factory()->create(['name' => 'Старое название']);

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->fillForm(['name' => 'Новое название'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($role->refresh()->name)->toBe('Новое название');

    Livewire::test(ListRoles::class)
        ->assertTableActionVisible('delete', $role)
        ->callTableAction('delete', $role);

    expect(Role::query()->whereKey($role->getKey())->exists())->toBeFalse();
});

test('системная роль не удаляется', function (): void {
    $this->actingAs(administrator());
    $systemRole = Role::query()->findOrFail(Role::ADMINISTRATOR_ID);

    Livewire::test(ListRoles::class)
        ->assertTableActionHidden('delete', $systemRole);
});

test('название системной роли не редактируется и не меняется сохранением', function (): void {
    $this->actingAs(administrator());
    $systemRole = Role::query()->findOrFail(Role::ADMINISTRATOR_ID);

    Livewire::test(EditRole::class, ['record' => $systemRole->getKey()])
        ->assertFormFieldDisabled('name')
        ->fillForm(['name' => 'Попытка переименования'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($systemRole->refresh()->name)->toBe(Role::ADMINISTRATOR_NAME);
});

test('права системной роли меняются, полный доступ от этого не зависит', function (): void {
    $administrator = administrator();
    $systemRole = Role::query()->findOrFail(Role::ADMINISTRATOR_ID);

    $this->actingAs($administrator);

    Livewire::test(EditRole::class, ['record' => $systemRole->getKey()])
        ->fillForm(['permissions' => [permissionId(Permission::UsersView)]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($systemRole->refresh()->permissions)->toHaveCount(1)
        ->and($administrator->fresh()?->can('delete', User::factory()->create()))->toBeTrue();
});

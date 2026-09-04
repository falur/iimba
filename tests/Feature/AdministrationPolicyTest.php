<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;

beforeEach(function (): void {
    applyDeploymentData();
});

test('системная роль разрешает все действия без назначенных прав', function (): void {
    $administrator = administrator();
    $account = User::factory()->create();
    $role = Role::factory()->create();

    expect($administrator->can('viewAny', User::class))->toBeTrue()
        ->and($administrator->can('create', User::class))->toBeTrue()
        ->and($administrator->can('update', $account))->toBeTrue()
        ->and($administrator->can('delete', $account))->toBeTrue()
        ->and($administrator->can('viewAny', Role::class))->toBeTrue()
        ->and($administrator->can('update', $role))->toBeTrue()
        ->and($administrator->can('delete', $role))->toBeTrue();
});

test('аккаунт с одним правом просмотра видит раздел, но не меняет его', function (): void {
    $user = givePermissions(User::factory()->create(), Permission::UsersViewAny, Permission::UsersView);
    $account = User::factory()->create();

    expect($user->can('viewAny', User::class))->toBeTrue()
        ->and($user->can('view', $account))->toBeTrue()
        ->and($user->can('create', User::class))->toBeFalse()
        ->and($user->can('update', $account))->toBeFalse()
        ->and($user->can('delete', $account))->toBeFalse();
});

test('аккаунт без прав раздела не видит его', function (): void {
    $user = givePermissions(User::factory()->create(), Permission::AdminAccess);

    expect($user->can('viewAny', User::class))->toBeFalse()
        ->and($user->can('viewAny', Role::class))->toBeFalse();
});

test('права одного раздела не открывают другой', function (): void {
    $user = givePermissions(User::factory()->create(), Permission::UsersViewAny, Permission::UsersUpdate);
    $role = Role::factory()->create();

    expect($user->can('viewAny', User::class))->toBeTrue()
        ->and($user->can('viewAny', Role::class))->toBeFalse()
        ->and($user->can('update', $role))->toBeFalse();
});

test('системная роль не удаляется даже администратором', function (): void {
    $administrator = administrator();
    $systemRole = Role::query()->findOrFail(Role::ADMINISTRATOR_ID);

    expect($administrator->can('delete', $systemRole))->toBeFalse();
});

test('название системной роли не меняется даже администратором', function (): void {
    $administrator = administrator();
    $systemRole = Role::query()->findOrFail(Role::ADMINISTRATOR_ID);

    expect($administrator->can('rename', $systemRole))->toBeFalse();
});

test('обычная роль удаляется и переименовывается по праву', function (): void {
    $user = givePermissions(
        User::factory()->create(),
        Permission::RolesUpdate,
        Permission::RolesDelete,
    );
    $role = Role::factory()->create();

    expect($user->can('rename', $role))->toBeTrue()
        ->and($user->can('delete', $role))->toBeTrue();
});

test('последний администратор не блокирует себя', function (): void {
    $administrator = administrator();

    expect($administrator->can('block', $administrator))->toBeFalse();
});

test('последний администратор не снимает системную роль с себя', function (): void {
    $administrator = administrator();

    expect($administrator->can('revokeAdministratorRole', $administrator))->toBeFalse();
});

test('администратор блокирует чужой аккаунт', function (): void {
    $administrator = administrator();
    $account = User::factory()->create();

    expect($administrator->can('block', $account))->toBeTrue()
        ->and($administrator->can('unblock', $account))->toBeTrue();
});

test('не последний администратор блокирует себя и снимает роль с себя', function (): void {
    $administrator = administrator();
    $second = User::factory()->create();
    $second->assignRole(Role::ADMINISTRATOR_ID);

    expect($administrator->fresh()?->can('block', $administrator))->toBeTrue()
        ->and($administrator->fresh()?->can('revokeAdministratorRole', $administrator))->toBeTrue();
});

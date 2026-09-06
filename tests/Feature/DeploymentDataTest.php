<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Spatie\Permission\Models\Permission as PermissionRecord;

test('update-миграции создают полный перечень прав', function (): void {
    applyDeploymentData();

    $names = PermissionRecord::query()
        ->where('guard_name', Permission::GUARD)
        ->pluck('name')
        ->all();

    expect($names)->toEqualCanonicalizing(Permission::names())
        ->and($names)->toHaveCount(count(Permission::cases()));
});

test('update-миграции создают системную роль без назначенных прав', function (): void {
    applyDeploymentData();

    $role = Role::query()->findOrFail(Role::ADMINISTRATOR_ID);

    expect($role->getKey())->toBe(Role::ADMINISTRATOR_ID)
        ->and($role->name)->toBe(Role::ADMINISTRATOR_NAME)
        ->and($role->guard_name)->toBe(Permission::GUARD)
        ->and($role->permissions)->toBeEmpty()
        ->and($role->isAdministrator())->toBeTrue();
});

test('системная роль получает идентификатор 1 даже когда роли уже заводились', function (): void {
    Role::factory()->count(3)->create();

    applyDeploymentData();

    $role = Role::query()->findOrFail(Role::ADMINISTRATOR_ID);

    expect($role->name)->toBe(Role::ADMINISTRATOR_NAME);
});

test('следующая роль после системной не занимает её идентификатор', function (): void {
    applyDeploymentData();

    $role = Role::factory()->create();

    expect($role->getKey())->not->toBe(Role::ADMINISTRATOR_ID);
});

test('при заданных переменных создаётся администратор с системной ролью', function (): void {
    Config::set('admin.email', 'owner@iimba.local');
    Config::set('admin.password', 'owner-password');

    applyDeploymentData();

    $administrator = User::query()->where('email', 'owner@iimba.local')->firstOrFail();

    expect($administrator->isAdministrator())->toBeTrue()
        ->and($administrator->password)->not->toBeNull()
        ->and($administrator->name)->toBeNull()
        ->and($administrator->hasCompletedProfile())->toBeFalse();
});

test('без переменных создаётся только роль, администратора нет', function (): void {
    Config::set('admin.email', '');
    Config::set('admin.password', '');

    applyDeploymentData();

    expect(Role::query()->whereKey(Role::ADMINISTRATOR_ID)->exists())->toBeTrue()
        ->and(User::query()->count())->toBe(0);
});

test('повторный запуск update-миграций не задваивает права и роль', function (): void {
    applyDeploymentData();
    applyDeploymentData();

    expect(PermissionRecord::query()->count())->toBe(count(Permission::cases()))
        ->and(Role::query()->count())->toBe(1);
});

test('update-миграция переименовывает права, заведённые в старой форме имени', function (): void {
    applyDeploymentData();

    PermissionRecord::query()
        ->where('name', Permission::UsersViewAny->value)
        ->where('guard_name', Permission::GUARD)
        ->update(['name' => 'users.viewAny']);

    $migration = require database_path('updates/2026_09_06_152921_rename_permissions_to_snake_case.php');

    $migration->up();

    $names = PermissionRecord::query()
        ->where('guard_name', Permission::GUARD)
        ->pluck('name')
        ->all();

    expect($names)->toContain(Permission::UsersViewAny->value)
        ->and($names)->not->toContain('users.viewAny');
});

<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Permission as PermissionRecord;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Применить справочные данные развёртывания: перечень прав и системную роль.
 * Тест получает ровно то состояние, которое даёт `php artisan update:migrate`.
 */
function applyDeploymentData(): void
{
    Artisan::call('update:migrate', ['--no-interaction' => true]);
}

/**
 * Выдать аккаунту права напрямую, без роли.
 */
function givePermissions(User $user, Permission ...$permissions): User
{
    foreach ($permissions as $permission) {
        PermissionRecord::findOrCreate($permission->value, Permission::GUARD);
    }

    $user->givePermissionTo(
        array_map(static fn (Permission $permission): string => $permission->value, $permissions),
    );

    return $user->fresh() ?? $user;
}

/**
 * Идентификатор записи права из справочника развёртывания.
 */
function permissionId(Permission $permission): int
{
    return (int) PermissionRecord::findByName($permission->value, Permission::GUARD)->getKey();
}

/**
 * Аккаунт с системной ролью администратора.
 */
function administrator(): User
{
    applyDeploymentData();

    $administrator = User::factory()->withPassword()->create();
    $administrator->assignRole(Role::ADMINISTRATOR_ID);

    return $administrator->fresh() ?? $administrator;
}

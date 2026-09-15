<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;

beforeEach(function (): void {
    applyDeploymentData();
});

test('обладатель системной роли открывает панель очередей', function (): void {
    $this->actingAs(administrator())->get('/horizon')->assertOk();
});

test('право входа в административную часть открывает панель очередей', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    expect($user->isAdministrator())->toBeFalse();

    $this->actingAs($user)->get('/horizon')->assertOk();
});

/*
 * Панель очередей стоит в группе `web`, поэтому заблокированного встречает
 * прекращение сессии: он уходит на страницу входа раньше, чем дело дойдёт
 * до проверки доступа. Панель Filament эти middleware не использует и отвечает 403.
 */
test('заблокированный администратор в панель очередей не попадает', function (): void {
    $administrator = administrator();
    $administrator->blocked_at = now();
    $administrator->save();

    $this->actingAs($administrator->refresh())->get('/horizon')->assertRedirect(route('login'));
});

test('заблокированный обладатель права входа в панель очередей не попадает', function (): void {
    $user = givePermissions(User::factory()->blocked()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($user)->get('/horizon')->assertRedirect(route('login'));
});

test('заблокированный аккаунт не проходит условие доступа в служебную часть', function (): void {
    $administrator = administrator();
    $administrator->blocked_at = now();
    $administrator->save();

    expect($administrator->refresh()->canAccessAdministration())->toBeFalse();
});

test('администратор без заполненного профиля открывает панель очередей', function (): void {
    $administrator = User::factory()->withoutProfile()->withPassword()->create();
    $administrator->assignRole(Role::ADMINISTRATOR_ID);

    expect($administrator->hasCompletedProfile())->toBeFalse();

    $this->actingAs($administrator->refresh())->get('/horizon')->assertOk();
});

test('аккаунт без права входа в панель очередей не попадает', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::UsersViewAny,
        Permission::UsersView,
    );

    $this->actingAs($user)->get('/horizon')->assertForbidden();
});

test('обычный пользователь в панель очередей не попадает', function (): void {
    $this->actingAs(User::factory()->create())->get('/horizon')->assertForbidden();
});

test('гость в панель очередей не попадает', function (): void {
    $this->get('/horizon')->assertForbidden();
});

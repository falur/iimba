<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;

beforeEach(function (): void {
    applyDeploymentData();
});

test('обладатель системной роли попадает в панель', function (): void {
    $administrator = administrator();

    expect($administrator->canAccessPanel(Filament::getPanel('admin')))->toBeTrue();
});

test('право входа открывает панель без системной роли', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    expect($user->isAdministrator())->toBeFalse()
        ->and($user->canAccessPanel(Filament::getPanel('admin')))->toBeTrue();
});

test('аккаунт с паролем без роли и права в панель не попадает', function (): void {
    $user = User::factory()->withPassword()->create();

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});

test('аккаунт с правами раздела, но без права входа в панель не попадает', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::UsersViewAny,
        Permission::UsersView,
    );

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});

test('заблокированный администратор в панель не попадает', function (): void {
    $administrator = administrator();
    $administrator->blocked_at = now();
    $administrator->save();

    expect($administrator->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});

test('заблокированный обладатель права входа в панель не попадает', function (): void {
    $user = givePermissions(User::factory()->blocked()->withPassword()->create(), Permission::AdminAccess);

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});

test('обычный пользователь без пароля в панель не попадает', function (): void {
    $user = User::factory()->create();

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});

test('гость получает форму входа панели', function (): void {
    $this->get('/admin')->assertRedirect('/admin/login');
});

test('вход в панель закрыт для аккаунта без права', function (): void {
    $user = User::factory()->withPassword()->create();

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

test('вход в панель открыт администратору', function (): void {
    $this->actingAs(administrator())->get('/admin')->assertOk();
});

test('администратор без заполненного имени открывает панель', function (): void {
    $administrator = User::factory()->withoutProfile()->withPassword()->create();
    $administrator->assignRole(Role::ADMINISTRATOR_ID);

    expect($administrator->getFilamentName())->toBe($administrator->email);

    $this->actingAs($administrator->refresh())->get('/admin')->assertOk();
});

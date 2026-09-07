<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;

beforeEach(function (): void {
    applyDeploymentData();
});

test('обладатель системной роли попадает в панель', function (): void {
    $this->actingAs(administrator())->get('/admin/users')->assertOk();
});

test('право входа открывает панель без системной роли', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    expect($user->isAdministrator())->toBeFalse();

    $this->actingAs($user)->get('/admin')->assertOk();
});

test('аккаунт с паролем без роли и права в панель не попадает', function (): void {
    $user = User::factory()->withPassword()->create();

    $this->actingAs($user)->get('/admin/users')->assertForbidden();
});

test('аккаунт с правами раздела, но без права входа в панель не попадает', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::UsersViewAny,
        Permission::UsersView,
    );

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

test('заблокированный администратор в панель не попадает', function (): void {
    $administrator = administrator();
    $administrator->blocked_at = now();
    $administrator->save();

    $this->actingAs($administrator->refresh())->get('/admin')->assertForbidden();
});

test('заблокированный обладатель права входа в панель не попадает', function (): void {
    $user = givePermissions(User::factory()->blocked()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

test('обычный пользователь без пароля в панель не попадает', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin')->assertForbidden();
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

test('меню панели группирует чаты и изображения перед денежными операциями', function (): void {
    $this->actingAs(administrator())->get('/admin')->assertSeeInOrder([
        'Инфопанель',
        'Чаты',
        'Чат-модели',
        'Чаты',
        'Изображения',
        'Модели изображений',
        'Генерации изображений',
        'Денежные операции',
        'Пользователи',
        'Роли',
    ]);
});

test('меню скрывает недоступные ресурсы и пустые группы', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess, Permission::UsersViewAny);

    $this->actingAs($user)->get('/admin')
        ->assertSeeText('Пользователи')
        ->assertDontSeeText('Чат-модели')
        ->assertDontSeeText('Чаты')
        ->assertDontSeeText('Изображения')
        ->assertDontSeeText('Денежные операции')
        ->assertDontSeeText('Роли');
});

<?php

declare(strict_types=1);

use App\Models\User;

test('стартовая страница открыта гостю и ведёт ко входу', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('login'), escape: false)
        ->assertSeeText('Войти');
});

test('вошедший с заполненным профилем со стартовой страницы уходит в кабинет', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertRedirect(route('app'));
});

test('вошедший без профиля остаётся на стартовой странице', function (): void {
    $this->actingAs(User::factory()->withoutProfile()->create())
        ->get(route('home'))
        ->assertOk();
});

test('юридические документы доступны гостю', function (): void {
    $this->get(route('legal.personal-data'))
        ->assertOk()
        ->assertSeeText('Политика в отношении обработки персональных данных');

    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertSeeText('Условия использования сервиса');
});

test('юридические документы доступны вошедшему', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('legal.personal-data'))->assertOk();
    $this->get(route('legal.terms'))->assertOk();
});

test('гостю закрыты кабинет и профиль', function (): void {
    $this->get(route('app'))->assertRedirect(route('login'));
    $this->get(route('profile'))->assertRedirect(route('login'));
});

test('страница входа открыта гостю', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertSeeText('Адрес почты');
});

test('лейаут кабинета показывает имя и выход', function (): void {
    $user = User::factory()->create(['name' => 'Пётр']);

    $this->actingAs($user)
        ->get(route('app'))
        ->assertOk()
        ->assertSeeText('Пётр')
        ->assertSeeText('Выйти')
        ->assertSee(route('logout'), escape: false);
});

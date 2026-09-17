<?php

declare(strict_types=1);

use App\Models\ChatModel;
use App\Models\User;

test('стартовая страница открыта гостю и ведёт ко входу', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('login'), escape: false)
        ->assertSeeText('Войти');
});

test('вошедший открывает главную и может вернуться в кабинет', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertSee(route('app'), escape: false)
        ->assertSeeText('Личный кабинет')
        ->assertDontSeeText('Войти');
});

test('вошедший без профиля остаётся на стартовой странице', function (): void {
    $this->actingAs(User::factory()->withoutProfile()->create())
        ->get(route('home'))
        ->assertOk();
});

test('юридические документы доступны гостю', function (): void {
    $this->get(route('legal.personal-data'))
        ->assertOk()
        ->assertSeeText('Политика в отношении обработки персональных данных')
        ->assertSeeText('ОГРНИП 319619600193607');

    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertSeeText('Условия использования сервиса')
        ->assertSeeText('ОГРНИП 319619600193607');
});

test('юридические документы доступны вошедшему', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('legal.personal-data'))->assertOk();
    $this->get(route('legal.terms'))->assertOk();
});

test('страница цен открыта гостю и показывает модели каталога', function (): void {
    ChatModel::factory()->create(['name' => 'Тестовая модель']);

    $this->get(route('prices'))
        ->assertOk()
        ->assertSeeText('Тестовая модель')
        ->assertSeeText('Переписки с языковыми моделями')
        ->assertSeeText('Изображения')
        ->assertSeeText('Видео')
        ->assertSeeText('100,00 ₽');
});

test('страница цен показывает минимальную сумму пополнения из настроек', function (): void {
    config(['billing.minimum_top_up_kopecks' => 250_00]);

    $this->get(route('prices'))
        ->assertOk()
        ->assertSeeText('250,00 ₽');
});

test('страница цен не показывает выключенную модель', function (): void {
    ChatModel::factory()->inactive()->create(['name' => 'Выключенная модель']);

    $this->get(route('prices'))
        ->assertOk()
        ->assertDontSeeText('Выключенная модель');
});

test('страница контактов открыта гостю и показывает реквизиты', function (): void {
    $this->get(route('contacts'))
        ->assertOk()
        ->assertSeeText('Енакаев Ильдар Хасянович')
        ->assertSeeText('319619600193607')
        ->assertSeeText('616614532321')
        ->assertSeeText('info@иимба.рф');
});

test('цены и контакты доступны вошедшему', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('prices'))->assertOk();
    $this->get(route('contacts'))->assertOk();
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

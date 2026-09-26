<?php

declare(strict_types=1);

use App\Livewire\Prices;
use App\Models\ChatModel;
use App\Models\User;
use Livewire\Livewire;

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

test('каталог цен показывает модели', function (): void {
    ChatModel::factory()->create(['name' => 'Тестовая модель']);

    Livewire::test(Prices::class)
        ->assertSeeText('Тестовая модель')
        ->assertSeeText('Переписки с языковыми моделями')
        ->assertSeeText('Изображения')
        ->assertSeeText('Видео')
        ->assertSeeText('100,00 ₽');
});

test('каталог цен показывает минимальную сумму пополнения из настроек', function (): void {
    config(['billing.minimum_top_up_kopecks' => 250_00]);

    Livewire::test(Prices::class)
        ->assertSeeText('250,00 ₽');
});

test('каталог цен не показывает выключенную модель', function (): void {
    ChatModel::factory()->inactive()->create(['name' => 'Выключенная модель']);

    Livewire::test(Prices::class)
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

test('контакты доступны вошедшему, а старая страница цен отсутствует', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get('/prices')->assertNotFound();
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

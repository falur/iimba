<?php

declare(strict_types=1);

use App\Http\Middleware\RequireCompleteProfile;
use App\Livewire\Auth\Profile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

test('вошедший без профиля с любого защищённого адреса попадает на профиль', function (): void {
    $this->actingAs(User::factory()->withoutProfile()->create());

    $this->get(route('app'))->assertRedirect(route('profile'));
    $this->get(route('profile'))->assertOk();
});

test('вошедший без согласия тоже попадает на профиль', function (): void {
    $this->actingAs(User::factory()->create(['consent_at' => null]));

    $this->get(route('app'))->assertRedirect(route('profile'));
});

test('юридические документы и выход доступны до заполнения профиля', function (): void {
    $this->actingAs(User::factory()->withoutProfile()->create());

    $this->get(route('legal.personal-data'))->assertOk();
    $this->get(route('legal.terms'))->assertOk();
    $this->post(route('logout'))->assertRedirect(route('home'));
});

test('форма профиля не принимает пустое имя', function (): void {
    $this->actingAs(User::factory()->withoutProfile()->create());

    Livewire::test(Profile::class)
        ->set('name', '')
        ->set('personalDataAccepted', true)
        ->set('termsAccepted', true)
        ->call('save')
        ->assertHasErrors(['name'])
        ->assertSeeText('Поле имя обязательно для заполнения.');
});

test('форма профиля не принимает форму без обоих подтверждений', function (): void {
    $user = User::factory()->withoutProfile()->create();
    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('name', 'Пётр')
        ->set('personalDataAccepted', true)
        ->set('termsAccepted', false)
        ->call('save')
        ->assertHasErrors(['termsAccepted'])
        ->assertSeeText('Нужно принять принятие условий использования.');

    Livewire::test(Profile::class)
        ->set('name', 'Пётр')
        ->set('personalDataAccepted', false)
        ->set('termsAccepted', true)
        ->call('save')
        ->assertHasErrors(['personalDataAccepted'])
        ->assertSeeText('Нужно принять согласие на обработку персональных данных.');

    expect($user->refresh()->hasCompletedProfile())->toBeFalse();
});

test('после сохранения профиля открыт кабинет', function (): void {
    $user = User::factory()->withoutProfile()->create();
    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('name', 'Пётр')
        ->set('personalDataAccepted', true)
        ->set('termsAccepted', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app'));

    $user->refresh();

    expect($user->name)->toBe('Пётр')
        ->and($user->consent_at)->not->toBeNull()
        ->and($user->hasCompletedProfile())->toBeTrue();

    $this->get(route('app'))->assertOk()->assertSeeText('Пётр');
});

test('заполнивший профиль на шаг профиля не возвращается', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('profile'))->assertRedirect(route('app'));
});

test('кабинет показывает приветствие и готовящиеся разделы', function (): void {
    $this->actingAs(User::factory()->create(['name' => 'Анна']));

    $this->get(route('app'))
        ->assertOk()
        ->assertSeeText('Здравствуйте, Анна')
        ->assertSeeText('Чаты')
        ->assertSeeText('Изображения')
        ->assertSeeText('Видео');
});

test('служебный запрос Livewire не перехватывается до заполнения профиля', function (): void {
    $user = User::factory()->withoutProfile()->create();

    Auth::login($user);

    $request = Request::create('/livewire/update', 'POST');
    $request->setRouteResolver(
        fn (): Route => (new Route('POST', 'livewire/update', []))->name('default-livewire.update'),
    );

    $response = app(RequireCompleteProfile::class)->handle($request, fn (): Response => new Response('дальше'));

    expect($response->getContent())->toBe('дальше');
});

test('загрузка файла Livewire не перехватывается до заполнения профиля', function (string $name): void {
    // Первый администратор создаётся развёртыванием и шага профиля не проходил,
    // но в панель попадает. Переадресация на профиль отвечала бы страницей там,
    // где браузер ждёт JSON: кнопка загрузки молча переставала бы работать,
    // а вместе с ней — картинка предпоказа и вставка изображений в записку.
    $user = User::factory()->withoutProfile()->create();

    Auth::login($user);

    $request = Request::create('/livewire/upload-file', 'POST');
    $request->setRouteResolver(
        fn (): Route => (new Route('POST', 'livewire/upload-file', []))->name($name),
    );

    $response = app(RequireCompleteProfile::class)->handle($request, fn (): Response => new Response('дальше'));

    expect($response->getContent())->toBe('дальше');
})->with([
    'загрузка файла' => 'livewire.upload-file',
    'предпросмотр файла' => 'livewire.preview-file',
]);

test('защищённый адрес перехватывается до заполнения профиля', function (): void {
    $user = User::factory()->withoutProfile()->create();

    Auth::login($user);

    $request = Request::create('/app', 'GET');
    $request->setRouteResolver(fn (): Route => (new Route('GET', 'app', []))->name('app'));

    $response = app(RequireCompleteProfile::class)->handle($request, fn (): Response => new Response('дальше'));

    expect($response->getStatusCode())->toBe(302)
        ->and($response->headers->get('Location'))->toBe(route('profile'));
});

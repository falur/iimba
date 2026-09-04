<?php

declare(strict_types=1);

use App\Actions\Auth\BlockUser;
use App\Actions\Auth\UnblockUser;
use App\Models\User;

test('заблокированный во время активной сессии теряет доступ на следующем запросе', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('app'))->assertOk();

    BlockUser::run($user, administrator());

    $this->get(route('app'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('notice');

    $this->assertGuest();
});

test('страница входа показывает сообщение о блокировке', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    BlockUser::run($user, administrator());

    $this->followingRedirects()
        ->get(route('app'))
        ->assertOk()
        ->assertSeeText('Аккаунт заблокирован');
});

test('снятие блокировки возвращает доступ', function (): void {
    $user = User::factory()->create();

    BlockUser::run($user, administrator());
    $this->actingAs($user)->get(route('app'))->assertRedirect(route('login'));

    UnblockUser::run($user, administrator());

    $this->actingAs($user->refresh())->get(route('app'))->assertOk();
});

test('заблокированный не проходит и на шаг профиля', function (): void {
    $user = User::factory()->withoutProfile()->blocked()->create();

    $this->actingAs($user)->get(route('profile'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('блокировка не мешает гостю пользоваться публичными страницами', function (): void {
    $this->get(route('home'))->assertOk();
    $this->get(route('legal.terms'))->assertOk();
    $this->get(route('login'))->assertOk();
});

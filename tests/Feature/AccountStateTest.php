<?php

declare(strict_types=1);

use App\Models\LoginCode;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;

test('аккаунт по умолчанию не заблокирован и имеет заполненный профиль', function (): void {
    $user = User::factory()->create();

    expect($user->isBlocked())->toBeFalse()
        ->and($user->hasCompletedProfile())->toBeTrue()
        ->and($user->password)->toBeNull();
});

test('состояние фабрики blocked отмечает аккаунт заблокированным', function (): void {
    $user = User::factory()->blocked()->create();

    expect($user->isBlocked())->toBeTrue()
        ->and($user->blocked_at)->not->toBeNull();
});

test('состояние фабрики withoutProfile оставляет аккаунт без имени и согласия', function (): void {
    $user = User::factory()->withoutProfile()->create();

    expect($user->hasCompletedProfile())->toBeFalse()
        ->and($user->name)->toBeNull()
        ->and($user->consent_at)->toBeNull();
});

test('профиль не считается заполненным без согласия', function (): void {
    $user = User::factory()->create(['consent_at' => null]);

    expect($user->hasCompletedProfile())->toBeFalse();
});

test('состояние фабрики withPassword сохраняет пароль хешем', function (): void {
    $user = User::factory()->withPassword('secret-password')->create();

    expect($user->password)->not->toBeNull()
        ->and($user->password)->not->toBe('secret-password')
        ->and(Hash::check('secret-password', (string) $user->password))->toBeTrue();
});

test('аккаунт создаётся без имени и пароля', function (): void {
    $user = new User;
    $user->email = 'code-login@iimba.local';
    $user->save();

    expect($user->refresh()->name)->toBeNull()
        ->and($user->password)->toBeNull();
});

test('фабрика роли создаёт роль приложения, доступную пакету прав', function (): void {
    $role = Role::factory()->create(['name' => 'Поддержка']);
    $user = User::factory()->create();

    $user->assignRole($role);

    expect($user->fresh()?->hasRole('Поддержка'))->toBeTrue()
        ->and($role->guard_name)->toBe('web')
        ->and($user->roles->first())->toBeInstanceOf(Role::class);
});

test('фабрика кода входа создаёт действующий код с нулём попыток', function (): void {
    $code = LoginCode::factory()->withCode('123456')->create();

    expect($code->attempts)->toBe(0)
        ->and($code->isExpired())->toBeFalse()
        ->and(Hash::check('123456', $code->code_hash))->toBeTrue();
});

test('состояние фабрики expired даёт просроченный код', function (): void {
    $code = LoginCode::factory()->expired()->create();

    expect($code->isExpired())->toBeTrue();
});

test('на один адрес не заводится два кода', function (): void {
    LoginCode::factory()->create(['email' => 'one@iimba.local']);

    expect(fn () => LoginCode::factory()->create(['email' => 'one@iimba.local']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('счётчик попыток не опускается ниже нуля', function (): void {
    $code = LoginCode::factory()->create();

    expect(fn () => $code->newQuery()->whereKey($code->getKey())->update(['attempts' => -1]))
        ->toThrow(QueryException::class);
});

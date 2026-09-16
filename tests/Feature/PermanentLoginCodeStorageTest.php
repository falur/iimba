<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;

test('постоянный код хранится в базе зашифрованным и читается через модель', function (): void {
    $user = User::factory()->withPermanentLoginCode('135790')->create();

    $stored = DB::table('users')->where(column: 'id', operator: '=', value: $user->getKey())->value('permanent_login_code');

    expect($stored)->toBeString()
        ->and($stored)->not->toBe('135790')
        ->and($user->fresh()?->permanent_login_code)->toBe('135790');
});

test('постоянный код не попадает в сериализацию модели', function (): void {
    $user = User::factory()->withPermanentLoginCode()->create();

    expect($user->toArray())->not->toHaveKey('permanent_login_code');
});

test('аккаунт с признаком и кодом входит по постоянному коду', function (): void {
    $user = User::factory()->withPermanentLoginCode()->create();

    expect($user->canLoginWithPermanentCode())->toBeTrue()
        ->and($user->permanent_login_code_enabled)->toBeTrue();
});

test('обычный аккаунт по умолчанию вход по постоянному коду не имеет', function (): void {
    $user = User::factory()->create();

    expect($user->canLoginWithPermanentCode())->toBeFalse()
        ->and($user->permanent_login_code)->toBeNull()
        ->and($user->permanent_login_code_enabled)->toBeFalse();
});

test('включённый признак без кода и код при снятом признаке вход не открывают', function (): void {
    $withoutCode = User::factory()->create(['permanent_login_code_enabled' => true]);
    $withoutFlag = User::factory()->create(['permanent_login_code' => '135790']);

    expect($withoutCode->canLoginWithPermanentCode())->toBeFalse()
        ->and($withoutFlag->canLoginWithPermanentCode())->toBeFalse()
        ->and($withoutFlag->permanent_login_code)->toBe('135790');
});

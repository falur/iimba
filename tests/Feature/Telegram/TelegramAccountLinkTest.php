<?php

declare(strict_types=1);

use App\Models\TelegramAccount;
use App\Models\User;
use Illuminate\Database\QueryException;

test('у аккаунта не бывает двух подключений', function (): void {
    $user = User::factory()->create();

    TelegramAccount::factory()->for($user)->create();

    expect(fn () => TelegramAccount::factory()->for($user)->create())
        ->toThrow(QueryException::class);
});

test('один Telegram не обслуживает два аккаунта', function (): void {
    TelegramAccount::factory()->create(['telegram_user_id' => 777_000_111]);

    expect(fn () => TelegramAccount::factory()->create(['telegram_user_id' => 777_000_111]))
        ->toThrow(QueryException::class);
});

test('удаление аккаунта уносит его подключение', function (): void {
    $account = TelegramAccount::factory()->create();

    $account->user->delete();

    expect(TelegramAccount::query()->whereKey($account->id)->exists())->toBeFalse();
});

test('получатель сообщений — аккаунт с подключением без отметки молчания', function (): void {
    $user = User::factory()->create();

    expect($user->isTelegramMessageRecipient())->toBeFalse();

    TelegramAccount::factory()->for($user)->create();

    expect($user->fresh()?->isTelegramMessageRecipient())->toBeTrue();
});

test('молчащее подключение получателем не делает', function (): void {
    $user = User::factory()->create();

    TelegramAccount::factory()->for($user)->muted()->create();

    $user = $user->fresh() ?? $user;

    expect($user->isTelegramMessageRecipient())->toBeFalse()
        ->and($user->telegramAccount?->isMuted())->toBeTrue();
});

test('имя человека в Telegram складывается из имени и фамилии', function (): void {
    $account = TelegramAccount::factory()->create(['first_name' => 'Иван', 'last_name' => 'Петров']);

    expect($account->displayName())->toBe('Иван Петров');

    $account->first_name = null;
    $account->last_name = null;

    expect($account->displayName())->toBeNull();
});

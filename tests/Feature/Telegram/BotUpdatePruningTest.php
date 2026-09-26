<?php

declare(strict_types=1);

use App\Actions\Telegram\PruneBotUpdates;
use App\Models\TelegramLinkToken;
use App\Models\TelegramUpdate;

/**
 * Разобранное обновление, полученное столько дней назад.
 */
function processedUpdateReceivedDaysAgo(int $days): TelegramUpdate
{
    return TelegramUpdate::factory()->processed()->create([
        'received_at' => now()->subDays($days),
    ]);
}

test('уборка удаляет разобранные обновления старше срока хранения', function (): void {
    $stale = processedUpdateReceivedDaysAgo(PruneBotUpdates::RETENTION_DAYS + 1);
    $fresh = processedUpdateReceivedDaysAgo(PruneBotUpdates::RETENTION_DAYS - 1);

    $pruned = app(PruneBotUpdates::class)->handle();

    expect($pruned->updates)->toBe(1)
        ->and($stale->fresh())->toBeNull()
        ->and($fresh->fresh())->not->toBeNull();
});

test('неразобранное обновление уборка не трогает, сколько бы ни пролежало', function (): void {
    // Пустая отметка разбора означает незавершённую работу: следующий круг
    // опроса обязан её увидеть, а Telegram о ней уже не спросишь.
    $pending = TelegramUpdate::factory()->create([
        'received_at' => now()->subYear(),
    ]);

    $pruned = app(PruneBotUpdates::class)->handle();

    expect($pruned->updates)->toBe(0)
        ->and($pending->fresh())->not->toBeNull();
});

test('уборка удаляет просроченные коды подключения и оставляет действующие', function (): void {
    $expired = TelegramLinkToken::factory()->expired()->create();
    $living = TelegramLinkToken::factory()->create();

    $pruned = app(PruneBotUpdates::class)->handle();

    expect($pruned->linkTokens)->toBe(1)
        ->and($expired->fresh())->toBeNull()
        ->and($living->fresh())->not->toBeNull();
});

test('команда уборки отчитывается о каждом сроке отдельно', function (): void {
    processedUpdateReceivedDaysAgo(PruneBotUpdates::RETENTION_DAYS + 1);
    TelegramLinkToken::factory()->expired()->create();

    $this->artisan('telegram:prune-updates')
        ->expectsOutputToContain('Удалено обновлений бота: 1, просроченных кодов подключения: 1.')
        ->assertSuccessful();
});

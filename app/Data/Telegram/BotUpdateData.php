<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use App\Enums\BotUpdateKind;
use Spatie\LaravelData\Data;

/**
 * Разобранное обновление бота. Приложение спрашивает Telegram само, поэтому
 * вопроса подлинности здесь нет — но из обновления всё равно берётся только
 * то, что ему нужно.
 */
final class BotUpdateData extends Data
{
    /**
     * @param  string|null  $startToken  токен подключения из стартового параметра ссылки
     */
    public function __construct(
        public BotUpdateKind $kind,
        public TelegramIdentityData $identity,
        public ?string $startToken = null,
    ) {}
}

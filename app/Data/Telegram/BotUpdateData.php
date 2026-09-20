<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use App\Enums\BotUpdateKind;
use Spatie\LaravelData\Data;

/**
 * Разобранное обновление бота. Подлинность обращения подтверждает секретный
 * заголовок, поэтому содержимому обновления можно верить — но приложение всё
 * равно берёт из него только то, что ему нужно.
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

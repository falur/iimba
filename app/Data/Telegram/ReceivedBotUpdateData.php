<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use Spatie\LaravelData\Data;

/**
 * Обновление, пришедшее опросом. Наружу выходит не только разобранная его
 * часть: номер обновления служит и подтверждением для Telegram, и защитой
 * от повтора, а тело хранится для разбора происшествий постфактум.
 */
final class ReceivedBotUpdateData extends Data
{
    /**
     * @param  int  $updateId  номер обновления у Telegram
     * @param  string  $payload  тело обновления ровно как пришло
     * @param  BotUpdateData|null  $update  разобранное обновление; `null` — вид приложению не нужен
     */
    public function __construct(
        public int $updateId,
        public string $payload,
        public ?BotUpdateData $update,
    ) {}
}

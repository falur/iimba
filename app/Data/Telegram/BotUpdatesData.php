<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use Spatie\LaravelData\Data;

/**
 * Порция обновлений, забранная у Telegram опросом. Приложению интересны
 * не все виды обновлений, поэтому разобранных здесь может быть меньше,
 * чем пришло, — а отметку продолжения двигают все пришедшие.
 */
final class BotUpdatesData extends Data
{
    /**
     * @param  array<int, BotUpdateData>  $updates  разобранные обновления в порядке их получения
     * @param  int|null  $nextOffset  с какого номера спрашивать дальше; `null` — порция пуста
     */
    public function __construct(
        public array $updates,
        public ?int $nextOffset,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use Spatie\LaravelData\Data;

/**
 * Порция обновлений, забранная у Telegram опросом. Приложению интересны
 * не все виды обновлений, но записываются и подтверждаются все пришедшие:
 * неразобранный вид тоже считается полученным, иначе Telegram отдавал бы
 * его снова и снова.
 */
final class BotUpdatesData extends Data
{
    /**
     * @param  array<int, ReceivedBotUpdateData>  $updates  пришедшие обновления в порядке их получения
     */
    public function __construct(public array $updates) {}
}

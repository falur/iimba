<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use Spatie\LaravelData\Data;

/**
 * Что убрала суточная уборка. Счётчики разведены: обновления и коды
 * подключения живут своими сроками, и общее число ни о чём не говорит.
 */
final class BotPruningResultData extends Data
{
    /**
     * @param  int  $updates  удалено разобранных обновлений старше срока хранения
     * @param  int  $linkTokens  удалено просроченных кодов подключения
     */
    public function __construct(
        public int $updates,
        public int $linkTokens,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Data\System;

use Spatie\LaravelData\Data;

/**
 * Сроки одной задачи очереди, найденной в каталоге действий: сколько живёт
 * сама задача и сколько держится её блокировка уникальности. Пустой срок
 * означает, что объявления нет вовсе — не то же самое, что ноль: проверить
 * такую задачу нечем, и проверка настроек об этом говорит вслух.
 */
final class QueueJobTimingData extends Data
{
    /**
     * @param  string  $actionClass  класс действия, у которого есть точка входа очереди
     * @param  int|null  $timeoutSeconds  срок самой задачи; `null` — константа не объявлена
     * @param  bool  $isUnique  объявлена ли задача уникальной
     * @param  int|null  $uniqueForSeconds  срок блокировки уникальности; `null` — константа не объявлена
     */
    public function __construct(
        public string $actionClass,
        public ?int $timeoutSeconds,
        public bool $isUnique,
        public ?int $uniqueForSeconds,
    ) {}
}

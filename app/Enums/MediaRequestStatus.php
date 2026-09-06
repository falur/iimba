<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Состояние запроса в очереди провайдера. Приложение опрашивает его,
 * пока запрос не завершится: входящих соединений от провайдера
 * приложение не принимает.
 */
enum MediaRequestStatus: string
{
    /** Запрос принят и ждёт своей очереди. */
    case Queued = 'queued';

    /** Провайдер выполняет запрос. */
    case Running = 'running';

    /** Запрос выполнен, результат можно забирать. */
    case Completed = 'completed';

    /**
     * Завершён ли запрос: дальше опрашивать статус незачем.
     */
    public function isCompleted(): bool
    {
        return $this === self::Completed;
    }
}

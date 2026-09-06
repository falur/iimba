<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Чем закончился ответ модели. У сообщения пользователя статус всегда `Completed`.
 */
enum ChatMessageStatus: string
{
    /** Поток дошёл до конца, ответ полный. */
    case Completed = 'completed';

    /** Пользователь остановил генерацию: сохранена пришедшая часть. */
    case Stopped = 'stopped';

    /** Сбой провайдера, прокси или таймаут: списания нет, удержание возвращается. */
    case Failed = 'failed';

    /**
     * Название статуса для интерфейса.
     */
    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Завершён',
            self::Stopped => 'Остановлен',
            self::Failed => 'Ошибка',
        };
    }

    /**
     * Списываются ли за такой ответ деньги: при сбое провайдер работу не выполнил.
     */
    public function isChargeable(): bool
    {
        return match ($this) {
            self::Completed, self::Stopped => true,
            self::Failed => false,
        };
    }
}

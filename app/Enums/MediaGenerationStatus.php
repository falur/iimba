<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Состояние генерации медиа — изображения или видео. Путь у обоих доменов
 * один, поэтому и статус общий. Он живёт в базе, а не в состоянии компонента,
 * поэтому результат доходит независимо от открытой вкладки.
 */
enum MediaGenerationStatus: string
{
    /** Запись создана запуском, задача выполнения ещё не взяла её в работу. */
    case Queued = 'queued';

    /** Провайдер принял запрос и выдал идентификатор; идёт опрос статуса. */
    case Running = 'running';

    /** Результат скачан и сохранён, фактическая стоимость списана. */
    case Succeeded = 'succeeded';

    /** Отказ провайдера, истёкший срок или несостоявшееся скачивание: удержание возвращено. */
    case Failed = 'failed';

    /** Отменена пользователем до начала выполнения: удержание возвращено. */
    case Cancelled = 'cancelled';

    /**
     * Название статуса для интерфейса.
     */
    public function label(): string
    {
        return match ($this) {
            self::Queued => 'В очереди',
            self::Running => 'Выполняется',
            self::Succeeded => 'Готово',
            self::Failed => 'Ошибка',
            self::Cancelled => 'Отменена',
        };
    }

    /**
     * Завершена ли генерация: дальше статус не меняется.
     */
    public function isFinished(): bool
    {
        return match ($this) {
            self::Succeeded, self::Failed, self::Cancelled => true,
            self::Queued, self::Running => false,
        };
    }

    /**
     * Занимает ли генерация место в пределе одновременных генераций
     * и нужно ли опрашивать её состояние.
     */
    public function isPending(): bool
    {
        return ! $this->isFinished();
    }

    /**
     * Незавершённые статусы: ими запрос отбирает генерации, за которыми
     * ещё нужно следить.
     *
     * @return array<int, self>
     */
    public static function pending(): array
    {
        return array_values(array_filter(
            array: self::cases(),
            callback: static fn (self $status): bool => $status->isPending(),
        ));
    }

    /**
     * Можно ли отменить генерацию: после начала выполнения отмена недоступна.
     */
    public function isCancellable(): bool
    {
        return $this === self::Queued;
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\MediaGenerationKind;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;

/**
 * Именованная блокировка завершения генерации. Опрос может прийти к одной
 * генерации дважды — повторной доставкой задачи или после того, как её вернул
 * в обработку сторож, — а файл результата прикрепляется к генерации до
 * транзакции со списанием. Без блокировки два одновременных завершения успели
 * бы прикрепить две копии файла прежде, чем блокировка внутри транзакции
 * отсекла бы двойное списание.
 */
final class MediaGenerationLock
{
    /**
     * Сколько живёт взятая блокировка: дольше самого долгого завершения,
     * то есть дольше срока задачи опроса, внутри которой оно идёт. Секунды.
     */
    private const int LIFETIME_SECONDS = 300;

    public function __construct(private readonly LockProvider $lockProvider) {}

    /**
     * Блокировка завершения одной генерации.
     */
    public function completion(MediaGenerationKind $kind, int $generationId): Lock
    {
        return $this->lockProvider->lock(
            name: 'media-generation:complete:'.$kind->value.':'.$generationId,
            seconds: self::LIFETIME_SECONDS,
        );
    }
}

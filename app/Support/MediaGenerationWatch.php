<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\MediaGenerationKind;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Отметка присмотра за генерацией: запись в общем хранилище на срок, к которому
 * очередной шаг обработки обязан завершиться. Ставит её тот, кто планирует
 * следующий шаг, и сама себя она не продлевает — погибший шаг даёт ей
 * протухнуть, и сторож видит брошенную генерацию.
 *
 * Отметка живёт в кэше, а не колонкой таблицы: запись в базу на каждый опрос
 * каждые пять секунд не оправдана.
 */
final class MediaGenerationWatch
{
    public function __construct(private readonly Cache $cache) {}

    /**
     * Присмотреть за генерацией на отведённый шагу срок в секундах.
     */
    public function mark(MediaGenerationKind $kind, int $generationId, int $seconds): void
    {
        $this->cache->put(key: $this->key(kind: $kind, generationId: $generationId), value: true, ttl: $seconds);
    }

    /**
     * Есть ли действующая отметка: генерация без неё считается брошенной.
     */
    public function isWatched(MediaGenerationKind $kind, int $generationId): bool
    {
        return $this->cache->get($this->key(kind: $kind, generationId: $generationId)) === true;
    }

    private function key(MediaGenerationKind $kind, int $generationId): string
    {
        return 'media-generation:watch:'.$kind->value.':'.$generationId;
    }
}

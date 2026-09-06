<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Флаг остановки генерации в чате. Чтение потока и нажатие кнопки «Остановить» —
 * разные HTTP-запросы, общего состояния в памяти у них нет, поэтому флаг живёт
 * в общем хранилище. Он привязан к чату: одновременно в чате идёт не больше
 * одного ответа, а его номер браузеру заранее не известен.
 */
final class ChatStopSignal
{
    /** Сколько живёт невостребованный флаг: дольше самого долгого ответа он не нужен. */
    private const int LIFETIME_MINUTES = 30;

    public function __construct(private readonly Cache $cache) {}

    /**
     * Попросить остановить генерацию текущего ответа в чате.
     */
    public function request(int $chatId): void
    {
        $this->cache->put(key: $this->key($chatId), value: true, ttl: now()->addMinutes(self::LIFETIME_MINUTES));
    }

    /**
     * Просили ли остановить генерацию текущего ответа в чате.
     */
    public function isRequested(int $chatId): bool
    {
        return $this->cache->get($this->key($chatId)) === true;
    }

    /**
     * Снять флаг: он относится только к одному ответу.
     */
    public function forget(int $chatId): void
    {
        $this->cache->forget($this->key($chatId));
    }

    private function key(int $chatId): string
    {
        return 'chat:stop:'.$chatId;
    }
}

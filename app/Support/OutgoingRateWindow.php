<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Sleep;

/**
 * Окно частоты исходящих обращений к внешнему источнику. Счётчик живёт
 * в общем кэше, как и отметка присмотра за генерацией, поэтому предел общий
 * на все обработчики приложения: внешний источник считает запросы учётной
 * записи проекта, а не пользователя.
 *
 * Запрос берёт место, увеличивая счётчик текущего окна; превысивший предел
 * возвращает место и ждёт равными шагами, пока окно не сменится или место
 * не освободится. Ждать вечно нельзя — обработчиков PHP немного, — поэтому
 * ожидание ограничено бюджетом, по истечении которого место не берётся вовсе.
 *
 * Ни о конкретном источнике, ни о редакторе класс не знает: имя окна, предел,
 * длину окна и бюджет ожидания задаёт вызывающий.
 */
final class OutgoingRateWindow
{
    public function __construct(
        private readonly Cache $cache,
        private readonly LockProvider $lockProvider,
    ) {}

    /**
     * Взять место в окне. `false` — места не нашлось за отведённый бюджет
     * либо окно закрыто отказом самого источника.
     *
     * Бюджет отсчитывается шагами ожидания, а не часами: шаг — единственное,
     * что здесь двигает время, и на подменённом ожидании счёт остаётся верным.
     */
    public function take(
        string $name,
        int $limit,
        int $windowSeconds,
        int $waitBudgetSeconds,
        int $waitStepMilliseconds,
    ): bool {
        $steps = $waitStepMilliseconds > 0
            ? intdiv(num1: $waitBudgetSeconds * 1000, num2: $waitStepMilliseconds)
            : 0;

        for ($step = 0; ; $step++) {
            if ($this->isOpen($name) && $this->increment(name: $name, limit: $limit, windowSeconds: $windowSeconds)) {
                return true;
            }

            if ($step >= $steps) {
                return false;
            }

            Sleep::usleep($waitStepMilliseconds * 1000);
        }
    }

    /**
     * Закрыть окно на указанный срок: источник сам сказал, что запросов
     * слишком много, и до названного им момента остальные обработчики
     * в закрытую дверь не бьются.
     */
    public function close(string $name, int $seconds): void
    {
        if ($seconds < 1) {
            return;
        }

        $this->cache->put(key: $this->closedKey($name), value: true, ttl: $seconds);
    }

    /**
     * Именованная блокировка одинакового обращения: ушедший наружу запрос
     * держит её, а такой же второй дожидается его результата в кэше вместо
     * того, чтобы занимать второе место в окне.
     */
    public function lock(string $name, string $subject, int $seconds): Lock
    {
        return $this->lockProvider->lock(
            name: 'outgoing-rate:lock:'.$name.':'.$subject,
            seconds: $seconds,
        );
    }

    /**
     * Занять место в текущем окне. Место, оказавшееся сверх предела,
     * возвращается сразу: иначе счётчик рос бы от самих отказов и держал
     * окно закрытым до его смены.
     */
    private function increment(string $name, int $limit, int $windowSeconds): bool
    {
        $key = $this->windowKey(name: $name, windowSeconds: $windowSeconds);

        $this->cache->add(key: $key, value: 0, ttl: $windowSeconds);

        $taken = $this->cache->increment($key);

        if (is_int($taken) && $taken <= $limit) {
            return true;
        }

        $this->cache->decrement($key);

        return false;
    }

    private function isOpen(string $name): bool
    {
        return $this->cache->get($this->closedKey($name)) !== true;
    }

    /**
     * Ключ счётчика текущего окна: со сменой окна меняется и он, поэтому
     * счётчик обнуляется сам, а прежний ключ уходит по своему сроку жизни.
     */
    private function windowKey(string $name, int $windowSeconds): string
    {
        $window = $windowSeconds > 0 ? intdiv(num1: now()->getTimestamp(), num2: $windowSeconds) : 0;

        return 'outgoing-rate:window:'.$name.':'.$window;
    }

    private function closedKey(string $name): string
    {
        return 'outgoing-rate:closed:'.$name;
    }
}

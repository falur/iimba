<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Actions\Billing\ReleaseHold;
use App\Enums\MediaGenerationStatus;
use App\Models\AudioGeneration;
use App\Models\BalanceOperation;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Отмена генерации, ещё не ушедшей к провайдеру. Запись берётся под блокировкой:
 * одновременные отмена и старт задачи разрешаются в пользу того, кто занял
 * блокировку первым. Удержание возвращается целиком, списания нет.
 */
final class CancelAudioGeneration
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly ReleaseHold $releaseHold,
    ) {}

    /**
     * Возвращает `true`, если генерация отменена этим вызовом.
     */
    public function handle(int $generationId): bool
    {
        return $this->connection->transaction(function () use ($generationId): bool {
            $locked = AudioGeneration::query()
                ->whereKey($generationId)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof AudioGeneration || ! $locked->isCancellable()) {
                return false;
            }

            $locked->status = MediaGenerationStatus::Cancelled;
            $locked->finished_at = now();
            $locked->save();

            $hold = $locked->activeHold();

            if ($hold instanceof BalanceOperation) {
                $this->releaseHold->handle(
                    hold: $hold,
                    idempotencyKey: 'audio-generation:'.$locked->id.':cancel-release',
                );
            }

            return true;
        });
    }
}

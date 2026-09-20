<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Actions\Billing\ReleaseHold;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use App\Models\AudioGeneration;
use App\Models\BalanceOperation;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Единый путь отказа: отказ провайдера, истёкший срок и несостоявшееся
 * скачивание ведут к одному исходу — сохранённая причина, полный возврат
 * удержания и понятная пользователю формулировка. Списания нет.
 */
final class FailAudioGeneration
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly ReleaseHold $releaseHold,
    ) {}

    /**
     * Возвращает `true`, если генерация переведена в отказ этим вызовом.
     */
    public function handle(int $generationId, MediaGenerationFailureReason $reason): bool
    {
        return $this->connection->transaction(function () use ($generationId, $reason): bool {
            $locked = AudioGeneration::query()
                ->whereKey($generationId)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof AudioGeneration || $locked->status->isFinished()) {
                return false;
            }

            $locked->status = MediaGenerationStatus::Failed;
            $locked->failure_reason = $reason;
            $locked->finished_at = now();
            $locked->save();

            $hold = $locked->activeHold();

            if ($hold instanceof BalanceOperation) {
                $this->releaseHold->handle(
                    hold: $hold,
                    idempotencyKey: 'audio-generation:'.$locked->id.':fail-release',
                );
            }

            return true;
        });
    }
}

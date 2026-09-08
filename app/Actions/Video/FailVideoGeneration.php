<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Actions\Billing\ReleaseHold;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use App\Models\BalanceOperation;
use App\Models\VideoGeneration;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Единый путь отказа: отказ провайдера, истёкший срок и несостоявшееся
 * скачивание ведут к одному исходу — сохранённая причина, полный возврат
 * удержания и понятная пользователю формулировка. Списания нет.
 */
final class FailVideoGeneration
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
            $locked = VideoGeneration::query()
                ->whereKey($generationId)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof VideoGeneration || $locked->status->isFinished()) {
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
                    idempotencyKey: 'video-generation:'.$locked->id.':fail-release',
                );
            }

            return true;
        });
    }
}

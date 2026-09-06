<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Actions\Billing\ReleaseHold;
use App\Enums\ImageGenerationFailureReason;
use App\Enums\ImageGenerationStatus;
use App\Models\BalanceOperation;
use App\Models\ImageGeneration;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Единый путь отказа: отказ провайдера, истёкший срок и несостоявшееся
 * скачивание ведут к одному исходу — сохранённая причина, полный возврат
 * удержания и понятная пользователю формулировка. Списания нет.
 */
final class FailImageGeneration
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly ReleaseHold $releaseHold,
    ) {}

    /**
     * Возвращает `true`, если генерация переведена в отказ этим вызовом.
     */
    public function handle(int $generationId, ImageGenerationFailureReason $reason): bool
    {
        return $this->connection->transaction(function () use ($generationId, $reason): bool {
            $locked = ImageGeneration::query()
                ->whereKey($generationId)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof ImageGeneration || $locked->status->isFinished()) {
                return false;
            }

            $locked->status = ImageGenerationStatus::Failed;
            $locked->failure_reason = $reason;
            $locked->finished_at = now();
            $locked->save();

            $hold = $locked->activeHold();

            if ($hold instanceof BalanceOperation) {
                $this->releaseHold->handle(
                    hold: $hold,
                    idempotencyKey: 'image-generation:'.$locked->id.':fail-release',
                );
            }

            return true;
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Actions\Billing\ReleaseHold;
use App\Actions\Telegram\NotifyGenerationFinished;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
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
        private readonly NotifyGenerationFinished $notifyGenerationFinished,
    ) {}

    /**
     * Возвращает `true`, если генерация переведена в отказ этим вызовом.
     */
    public function handle(int $generationId, MediaGenerationFailureReason $reason): bool
    {
        $failed = $this->connection->transaction(function () use ($generationId, $reason): bool {
            $locked = ImageGeneration::query()
                ->whereKey($generationId)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof ImageGeneration || $locked->status->isFinished()) {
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
                    idempotencyKey: 'image-generation:'.$locked->id.':fail-release',
                );
            }

            return true;
        });

        if ($failed) {
            // Сообщение уходит только после фиксации транзакции и судьбу
            // генерации не меняет: его неудача не трогает ни статус, ни деньги.
            $this->notifyGenerationFinished->handle(
                kind: MediaGenerationKind::Image,
                generationId: $generationId,
            );
        }

        return $failed;
    }
}

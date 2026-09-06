<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Models\BalanceOperation;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Закрытие удержания без списания: провайдер работу не выполнил либо срок
 * удержания истёк. Баланс не двигается — освобождается доступный остаток.
 */
final class ReleaseHold
{
    use AsAction;

    public function __construct(private readonly ConnectionInterface $connection) {}

    /**
     * Возвращает `true`, если удержание закрыто этим вызовом.
     */
    public function handle(BalanceOperation $hold, string $idempotencyKey): bool
    {
        return $this->connection->transaction(function () use ($hold, $idempotencyKey): bool {
            $locked = BalanceOperation::query()
                ->whereKey($hold->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isActiveHold()) {
                return false;
            }

            $locked->status = BalanceOperationStatus::Closed;
            $locked->closed_at = now();
            $locked->save();

            $release = new BalanceOperation;
            $release->user_id = $locked->user_id;
            $release->type = BalanceOperationType::HoldRelease;
            $release->direction = BalanceOperationDirection::Plus;
            $release->amount = $locked->amount;
            $release->status = BalanceOperationStatus::Closed;
            $release->idempotency_key = $idempotencyKey;
            $release->subject_type = $locked->subject_type;
            $release->subject_id = $locked->subject_id;
            $release->closed_at = now();

            $release->save();

            $hold->setRawAttributes($locked->getAttributes());

            return true;
        });
    }
}

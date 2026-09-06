<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\BalanceAdjustmentData;
use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Models\BalanceOperation;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Корректировка баланса администратором. Ошибочная операция не редактируется
 * и не удаляется — она исправляется новой корректировкой, поэтому запись
 * хранит автора и причину.
 */
final class AdjustBalance
{
    use AsAction;

    public function __construct(private readonly ConnectionInterface $connection) {}

    public function handle(User $account, User $author, BalanceAdjustmentData $data): BalanceOperation
    {
        return $this->connection->transaction(function () use ($account, $author, $data): BalanceOperation {
            $locked = User::query()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();

            $adjustment = new BalanceOperation;
            $adjustment->user_id = $locked->id;
            $adjustment->type = BalanceOperationType::Adjustment;
            $adjustment->direction = $data->direction;
            $adjustment->amount = $data->amount;
            $adjustment->status = BalanceOperationStatus::Closed;
            $adjustment->idempotency_key = 'adjustment:'.Str::uuid()->toString();
            $adjustment->author_id = $author->id;
            $adjustment->reason = $data->reason;
            $adjustment->closed_at = now();

            $adjustment->save();

            $data->direction === BalanceOperationDirection::Plus
                ? $locked->increment(column: 'balance', amount: $data->amount)
                : $locked->decrement(column: 'balance', amount: $data->amount);

            $account->setAttribute(key: 'balance', value: $locked->balance);

            return $adjustment;
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Models\BalanceOperation;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Зачисление подтверждённой оплаты на баланс. Единственное место, где баланс
 * растёт от пополнения: в обход журнала он не меняется. Повторный вызов с тем
 * же ключом идемпотентности второй раз не зачисляет — за этим стоит
 * уникальный ключ записи журнала.
 */
final class CreditBalance
{
    use AsAction;

    public function __construct(private readonly ConnectionInterface $connection) {}

    /**
     * Возвращает созданное зачисление или `null`, если операция с таким ключом
     * идемпотентности уже проведена либо зачислять нечего.
     */
    public function handle(
        User $user,
        int $amount,
        string $idempotencyKey,
        ?Model $subject = null,
    ): ?BalanceOperation {
        if ($amount <= 0) {
            return null;
        }

        return $this->connection->transaction(function () use ($user, $amount, $idempotencyKey, $subject): ?BalanceOperation {
            $alreadyCredited = BalanceOperation::query()
                ->where(column: 'idempotency_key', operator: '=', value: $idempotencyKey)
                ->exists();

            if ($alreadyCredited) {
                return null;
            }

            $account = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $credit = new BalanceOperation;
            $credit->user_id = $account->id;
            $credit->type = BalanceOperationType::TopUp;
            $credit->direction = BalanceOperationDirection::Plus;
            $credit->amount = $amount;
            $credit->status = BalanceOperationStatus::Closed;
            $credit->idempotency_key = $idempotencyKey;
            $credit->closed_at = now();

            if ($subject instanceof Model) {
                $credit->subject()->associate($subject);
            }

            $credit->save();

            $account->increment(column: 'balance', amount: $amount);
            $user->setAttribute(key: 'balance', value: $account->balance);

            return $credit;
        });
    }
}

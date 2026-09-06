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
 * Уточнение уже сделанного списания по фактическому счёту провайдера:
 * недостача дописывается, переплата возвращается. Уточнение делает сверка,
 * а не администратор, поэтому ни автора, ни причины у него нет. Оно может
 * увести баланс в минус — он гасится ближайшим пополнением.
 */
final class ReconcileCharge
{
    use AsAction;

    public function __construct(private readonly ConnectionInterface $connection) {}

    /**
     * Возвращает созданное уточнение или `null`, если уточнять нечего либо
     * операция с таким ключом идемпотентности уже проведена.
     *
     * @param  int  $difference  расхождение в копейках: положительное списывается, отрицательное возвращается
     */
    public function handle(
        User $user,
        int $difference,
        ?int $providerCost,
        string $idempotencyKey,
        ?Model $subject = null,
    ): ?BalanceOperation {
        if ($difference === 0) {
            return null;
        }

        return $this->connection->transaction(function () use ($user, $difference, $providerCost, $idempotencyKey, $subject): ?BalanceOperation {
            $alreadyReconciled = BalanceOperation::query()
                ->where(column: 'idempotency_key', operator: '=', value: $idempotencyKey)
                ->exists();

            if ($alreadyReconciled) {
                return null;
            }

            $account = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $direction = $difference > 0 ? BalanceOperationDirection::Minus : BalanceOperationDirection::Plus;
            $amount = abs($difference);

            $reconciliation = new BalanceOperation;
            $reconciliation->user_id = $account->id;
            $reconciliation->type = BalanceOperationType::Reconciliation;
            $reconciliation->direction = $direction;
            $reconciliation->amount = $amount;
            $reconciliation->status = BalanceOperationStatus::Closed;
            $reconciliation->idempotency_key = $idempotencyKey;
            $reconciliation->provider_cost = $providerCost;
            $reconciliation->closed_at = now();

            if ($subject instanceof Model) {
                $reconciliation->subject()->associate($subject);
            }

            $reconciliation->save();

            $direction === BalanceOperationDirection::Plus
                ? $account->increment(column: 'balance', amount: $amount)
                : $account->decrement(column: 'balance', amount: $amount);

            $user->setAttribute(key: 'balance', value: $account->balance);

            return $reconciliation;
        });
    }
}

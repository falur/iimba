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
use Psr\Log\LoggerInterface;

/**
 * Списание фактической стоимости. Применяется и после удержания, и без него —
 * когда результат пришёл после автоматического возврата. Списание может увести
 * баланс в минус: фактическая стоимость бывает выше удержанной оценки.
 */
final class ChargeFunds
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Возвращает созданное списание или `null`, если операция с таким ключом
     * идемпотентности уже проведена либо списывать нечего.
     */
    public function handle(
        User $user,
        int $chargedAmount,
        ?int $providerCost,
        string $idempotencyKey,
        ?Model $subject = null,
    ): ?BalanceOperation {
        if ($chargedAmount <= 0) {
            return null;
        }

        return $this->connection->transaction(function () use ($user, $chargedAmount, $providerCost, $idempotencyKey, $subject): ?BalanceOperation {
            $alreadyCharged = BalanceOperation::query()
                ->where(column: 'idempotency_key', operator: '=', value: $idempotencyKey)
                ->exists();

            if ($alreadyCharged) {
                return null;
            }

            $account = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $charge = new BalanceOperation;
            $charge->user_id = $account->id;
            $charge->type = BalanceOperationType::Charge;
            $charge->direction = BalanceOperationDirection::Minus;
            $charge->amount = $chargedAmount;
            $charge->status = BalanceOperationStatus::Closed;
            $charge->idempotency_key = $idempotencyKey;
            $charge->provider_cost = $providerCost;
            $charge->closed_at = now();

            if ($subject instanceof Model) {
                $charge->subject()->associate($subject);
            }

            $charge->save();

            $account->decrement(column: 'balance', amount: $chargedAmount);
            $user->setAttribute(key: 'balance', value: $account->balance);

            $this->warnAboutNegativeBalance($account);

            return $charge;
        });
    }

    /**
     * Отрицательный баланс — ожидаемое следствие превышения факта над удержанием,
     * но он значит, что оценка удержания разошлась с фактом.
     */
    private function warnAboutNegativeBalance(User $account): void
    {
        if ($account->balance >= 0) {
            return;
        }

        $this->logger->warning(message: 'Списание увело баланс в минус.', context: [
            'user_id' => $account->id,
            'balance' => $account->balance,
        ]);
    }
}

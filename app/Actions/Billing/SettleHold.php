<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\BalanceOperation;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Завершение операции: удержание возвращается целиком и списывается
 * фактическая стоимость — одной неделимой транзакцией. Порознь возврат
 * и списание произойти не могут. Повторный вызов с тем же ключом
 * идемпотентности денег второй раз не списывает.
 */
final class SettleHold
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly ReleaseHold $releaseHold,
        private readonly ChargeFunds $chargeFunds,
    ) {}

    public function handle(
        User $user,
        ?BalanceOperation $hold,
        int $chargedAmount,
        ?int $providerCost,
        string $idempotencyKey,
        ?Model $subject = null,
    ): void {
        $this->connection->transaction(function () use ($user, $hold, $chargedAmount, $providerCost, $idempotencyKey, $subject): void {
            if ($hold instanceof BalanceOperation) {
                $this->releaseHold->handle(hold: $hold, idempotencyKey: $idempotencyKey.':release');
            }

            $this->chargeFunds->handle(
                user: $user,
                chargedAmount: $chargedAmount,
                providerCost: $providerCost,
                idempotencyKey: $idempotencyKey.':charge',
                subject: $subject,
            );
        });
    }
}

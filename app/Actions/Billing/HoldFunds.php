<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\HoldResultData;
use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Models\BalanceOperation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Удержание средств под начатую операцию. Баланс не двигается: удержание
 * уменьшает только доступный остаток, пока операция идёт. Повторный вызов
 * с тем же ключом идемпотентности возвращает уже созданное удержание.
 * Удержание без срока не закрывается фоновой операцией: снять его может
 * только та операция, под которую оно взято.
 */
final class HoldFunds
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(
        User $user,
        int $amount,
        string $idempotencyKey,
        ?CarbonImmutable $expiresAt = null,
        ?Model $subject = null,
    ): HoldResultData {
        return $this->connection->transaction(function () use ($user, $amount, $idempotencyKey, $expiresAt, $subject): HoldResultData {
            $existing = BalanceOperation::query()
                ->where(column: 'idempotency_key', operator: '=', value: $idempotencyKey)
                ->first();

            if ($existing instanceof BalanceOperation) {
                return HoldResultData::held($existing->id);
            }

            $account = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $availableBalance = $account->availableBalance();

            if ($availableBalance < $amount) {
                $shortfall = $amount - $availableBalance;

                $this->logger->warning(message: 'Операция не запущена: доступного баланса не хватает.', context: [
                    'user_id' => $account->id,
                    'shortfall_amount' => $shortfall,
                ]);

                return HoldResultData::insufficientFunds($shortfall);
            }

            $hold = new BalanceOperation;
            $hold->user_id = $account->id;
            $hold->type = BalanceOperationType::Hold;
            $hold->direction = BalanceOperationDirection::Minus;
            $hold->amount = $amount;
            $hold->status = BalanceOperationStatus::Active;
            $hold->idempotency_key = $idempotencyKey;
            $hold->expires_at = $expiresAt;

            if ($subject instanceof Model) {
                $hold->subject()->associate($subject);
            }

            $hold->save();

            return HoldResultData::held($hold->id);
        });
    }
}

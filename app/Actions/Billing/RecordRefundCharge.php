<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Models\BalanceOperation;
use App\Models\PaymentRefund;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Списание с баланса по исполненному возврату. Сумма уходит двумя записями
 * журнала: выплатой, которую пользователь получил на платёжное средство,
 * и удержанной комиссией провайдера за приём исходного платежа. Обе видны
 * пользователю: иначе возврат всего остатка оставлял бы ему неснимаемый хвост
 * величиной в комиссию, о котором история операций молчит.
 *
 * Повторный вызов по тому же возврату второй раз не списывает: за этим стоят
 * уникальные ключи записей журнала, выведенные из ключа возврата.
 */
final class RecordRefundCharge
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(User $user, PaymentRefund $refund): void
    {
        $this->connection->transaction(function () use ($user, $refund): void {
            $account = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $charged = $this->record(
                account: $account,
                refund: $refund,
                type: BalanceOperationType::Refund,
                amount: $refund->payout_amount,
                idempotencyKey: $refund->idempotency_key.':payout',
            );

            $charged += $this->record(
                account: $account,
                refund: $refund,
                type: BalanceOperationType::RefundFee,
                amount: $refund->fee_amount,
                idempotencyKey: $refund->idempotency_key.':fee',
            );

            if ($charged === 0) {
                return;
            }

            $account->decrement(column: 'balance', amount: $charged);
            $user->setAttribute(key: 'balance', value: $account->balance);

            $this->warnAboutNegativeBalance(account: $account, refund: $refund);
        });
    }

    /**
     * Запись журнала на сумму. Возвращает списанное: уже проведённая по этому
     * ключу операция и нулевая сумма баланс не двигают.
     */
    private function record(
        User $account,
        PaymentRefund $refund,
        BalanceOperationType $type,
        int $amount,
        string $idempotencyKey,
    ): int {
        if ($amount <= 0) {
            return 0;
        }

        $alreadyRecorded = BalanceOperation::query()
            ->where(column: 'idempotency_key', operator: '=', value: $idempotencyKey)
            ->exists();

        if ($alreadyRecorded) {
            return 0;
        }

        $operation = new BalanceOperation;
        $operation->user_id = $account->id;
        $operation->type = $type;
        $operation->direction = BalanceOperationDirection::Minus;
        $operation->amount = $amount;
        $operation->status = BalanceOperationStatus::Closed;
        $operation->idempotency_key = $idempotencyKey;
        $operation->closed_at = now();
        $operation->subject()->associate($refund);
        $operation->save();

        return $amount;
    }

    /**
     * Баланс ушёл в минус: возврат, сделанный на стороне провайдера, списывает
     * ровно возвращённую сумму, и она может оказаться больше остатка. Это то же
     * превышение, что и при уточнении по сверке, и погашается оно ближайшим
     * пополнением.
     */
    private function warnAboutNegativeBalance(User $account, PaymentRefund $refund): void
    {
        if ($account->balance >= 0) {
            return;
        }

        $this->logger->warning(message: 'Списание по возврату увело баланс в минус.', context: [
            'user_id' => $account->id,
            'refund_id' => $refund->id,
            'payment_id' => $refund->payment_id,
            'balance' => $account->balance,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\RefundAllocationData;
use App\Data\Billing\RefundStartResultData;
use App\Enums\RefundOrigin;
use App\Enums\RefundStatus;
use App\Models\PaymentRefund;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Запуск возврата средств из административной части. Сумма раскладывается
 * по оплаченным платежам, и каждая доля становится отдельным возвратом: вернуть
 * деньги вне платежа провайдер не умеет. Записи возвратов и удержания под них
 * создаются одной транзакцией — иначе запрос ушёл бы к провайдеру раньше,
 * чем средства заморожены.
 *
 * Наружу запуск не ходит вовсе: по каждому заведённому возврату он ставит
 * задачу отправки и на этом завершается. Обход провайдера в действии
 * администратора рос бы вместе с числом долей, а оборвавшись — оставлял бы
 * возвраты, до которых очередь не дошла, навсегда замороженными. Постановка
 * ждёт коммита, поэтому задача не начинает работу раньше, чем записи возвратов
 * и удержания попали в базу, а откат запуска задач не оставляет.
 */
final class StartRefund
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly CalculateRefundPlan $calculateRefundPlan,
        private readonly HoldFunds $holdFunds,
        private readonly SendRefundToProvider $sendRefundToProvider,
    ) {}

    public function handle(User $user, int $amount, string $reason, User $author): RefundStartResultData
    {
        $plan = $this->calculateRefundPlan->handle(user: $user, amount: $amount);

        if (! $plan->covers($amount)) {
            return RefundStartResultData::notReachable($plan->reachableAmount($amount));
        }

        try {
            $refunds = $this->connection->transaction(
                fn (): array => $this->createRefunds(user: $user, plan: $plan->allocations, reason: $reason, author: $author),
            );
        } catch (RefundHoldFailedException) {
            return RefundStartResultData::notReachable(
                $this->calculateRefundPlan->handle($user)->maximumAmount,
            );
        }

        return RefundStartResultData::started(
            refundIds: array_map(static fn (PaymentRefund $refund): int => $refund->id, $refunds),
            payoutAmount: $plan->payoutAmount,
            feeAmount: $plan->feeAmount,
        );
    }

    /**
     * Записи возвратов, удержания под них и задачи отправки. Удержание срока
     * не имеет: снимает его только применение состояния возврата, а фоновое
     * закрытие просроченных удержаний его не касается.
     *
     * Возврат, средства под который заморозить не удалось, не заводится вовсе:
     * доступный остаток мог уменьшиться между расчётом потолка и транзакцией,
     * и незамороженные деньги пользователь успел бы потратить, пока возврат
     * идёт. Отказ откатывает всю цепочку — доли одного запуска живут
     * самостоятельно только после того, как ушли провайдеру.
     *
     * @param  array<int, RefundAllocationData>  $plan
     * @return array<int, PaymentRefund>
     *
     * @throws RefundHoldFailedException
     */
    private function createRefunds(User $user, array $plan, string $reason, User $author): array
    {
        $refunds = [];

        foreach ($plan as $allocation) {
            $refund = new PaymentRefund;
            $refund->payment_id = $allocation->paymentId;
            $refund->amount = $allocation->amount;
            $refund->payout_amount = $allocation->payoutAmount;
            $refund->fee_amount = $allocation->feeAmount;
            $refund->status = RefundStatus::Pending;
            $refund->origin = RefundOrigin::Administration;
            $refund->idempotency_key = 'refund:'.Str::uuid()->toString();
            $refund->author_id = $author->id;
            $refund->reason = $reason;
            $refund->save();

            $hold = $this->holdFunds->handle(
                user: $user,
                amount: $refund->amount,
                idempotencyKey: $refund->idempotency_key.':hold',
                subject: $refund,
            );

            if (! $hold->isHeld) {
                throw new RefundHoldFailedException($hold->shortfallAmount);
            }

            $this->sendRefundToProvider->dispatchJob($refund->id);

            $refunds[] = $refund;
        }

        return $refunds;
    }
}

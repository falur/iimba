<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\RefundStateData;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\RefundStatus;
use App\Models\BalanceOperation;
use App\Models\PaymentRefund;
use Illuminate\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Применение состояния возврата, полученного от провайдера. Единственное место,
 * где возврат двигает баланс: к нему сходятся все три пути подтверждения —
 * ответ на создание возврата, уведомление провайдера и фоновая досверка.
 * Возврат, уже вышедший из ожидания, применение пропускает, поэтому повтор
 * по одному возврату списывает ровно один раз.
 */
final class ApplyRefundState
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly ReleaseHold $releaseHold,
        private readonly RecordRefundCharge $recordRefundCharge,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Возвращает возврат в состоянии, в котором он остался после применения,
     * или `null`, если возврата уже нет.
     */
    public function handle(int $refundId, RefundStateData $state): ?PaymentRefund
    {
        return $this->connection->transaction(function () use ($refundId, $state): ?PaymentRefund {
            $refund = PaymentRefund::query()->whereKey($refundId)->lockForUpdate()->first();

            if (! $refund instanceof PaymentRefund) {
                return null;
            }

            if (! $refund->isPending() || ! $state->isProviderAvailable) {
                return $refund;
            }

            return match ($state->status) {
                RefundStatus::Succeeded => $this->applySucceeded($refund),
                RefundStatus::Canceled => $this->cancel(refund: $refund, reason: $state->cancellationReason),
                default => $this->keepWaiting($refund),
            };
        });
    }

    /**
     * Провайдер исполнил возврат: удержание закрывается, а списание уходит
     * в журнал выплатой и удержанной комиссией.
     */
    private function applySucceeded(PaymentRefund $refund): PaymentRefund
    {
        $this->closeHold($refund);

        $refund->status = RefundStatus::Succeeded;
        $refund->succeeded_at = now();
        $refund->save();

        $this->recordRefundCharge->handle(user: $refund->payment->user, refund: $refund);

        return $refund;
    }

    /**
     * Возврат не состоялся: замороженные средства возвращаются, баланс
     * не двигается, причина отказа сохраняется. Приходит сюда только
     * подтверждённая отмена — вердикт провайдера или решение администратора
     * по возврату, который до провайдера не дошёл.
     */
    private function cancel(PaymentRefund $refund, ?string $reason): PaymentRefund
    {
        $this->closeHold($refund);

        $refund->status = RefundStatus::Canceled;
        $refund->cancellation_reason = $reason;
        $refund->save();

        $this->logger->warning(message: 'Возврат закрыт отменой.', context: [
            'refund_id' => $refund->id,
            'payment_id' => $refund->payment_id,
            'provider_refund_id' => $refund->provider_refund_id,
            'amount' => $refund->amount,
            'cancellation_reason' => $reason,
        ]);

        return $refund;
    }

    /**
     * Провайдер держит возврат открытым. Предельного срока у возврата нет:
     * закрыть его по таймауту значило бы разморозить средства, которые вот-вот
     * уйдут, — поэтому провисевший дольше порога только отмечается в журнале.
     *
     * Предупреждение пишется один раз: состояние возврата не меняется,
     * а досверка приходит каждую минуту, поэтому о сообщённом зависании
     * остаётся отметка в самой записи. Она ложится в ту же транзакцию,
     * что и применение состояния, — прогон, упавший после записи в журнал,
     * о том же возврате второй раз не сообщит.
     */
    private function keepWaiting(PaymentRefund $refund): PaymentRefund
    {
        $thresholdMinutes = $this->config->integer('billing.refund_pending_warning_minutes');

        if (! $refund->needsLongWaitReport($thresholdMinutes)) {
            return $refund;
        }

        $refund->long_wait_reported_at = now();
        $refund->save();

        $this->logger->warning(message: 'Возврат висит в ожидании дольше порога.', context: [
            'refund_id' => $refund->id,
            'payment_id' => $refund->payment_id,
            'provider_refund_id' => $refund->provider_refund_id,
            'amount' => $refund->amount,
            'threshold_minutes' => $thresholdMinutes,
        ]);

        return $refund;
    }

    /**
     * Удержание под возврат. Его нет у возврата, сделанного на стороне
     * провайдера: приложение такой возврат не начинало и средств не морозило.
     */
    private function closeHold(PaymentRefund $refund): void
    {
        $hold = BalanceOperation::query()
            ->where(column: 'subject_type', operator: '=', value: $refund->getMorphClass())
            ->where(column: 'subject_id', operator: '=', value: $refund->id)
            ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
            ->where(column: 'status', operator: '=', value: BalanceOperationStatus::Active)
            ->first();

        if (! $hold instanceof BalanceOperation) {
            return;
        }

        $this->releaseHold->handle(hold: $hold, idempotencyKey: $refund->idempotency_key.':hold-release');
    }
}

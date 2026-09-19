<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\RefundOrigin;
use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\PaymentRefund;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Отражение возврата, сделанного на стороне провайдера: администратором
 * в кабинете ЮKassa, поддержкой провайдера или разбирательством по платежу.
 * Такой возврат приложение не начинало и средств не морозило, поэтому запись
 * заводится сразу подтверждённой, а с баланса списывается ровно возвращённая
 * сумма: комиссия здесь не удерживается — сумму выплаты назначили не мы.
 * Баланс может уйти в минус, как и при уточнении по сверке.
 *
 * Путь к операции один — уведомление провайдера об исполненном возврате,
 * — и идемпотентность держится на ключе: повторная доставка второй записи
 * и второго списания не создаёт. Запись и списание идут одной транзакцией:
 * обрыв между ними оставил бы возврат исполненным без единой копейки списания,
 * а вернуться к нему уже некому — повторное уведомление найдёт готовую запись
 * и пройдёт мимо.
 */
final class ReflectProviderRefund
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly RecordRefundCharge $recordRefundCharge,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Возвращает заведённый возврат или `null`, если возврат с этим ключом
     * уже отражён либо отражать нечего.
     */
    public function handle(
        Payment $payment,
        int $amount,
        string $providerRefundId,
        string $idempotencyKey,
    ): ?PaymentRefund {
        if ($amount <= 0) {
            return null;
        }

        $refund = $this->connection->transaction(function () use ($payment, $amount, $providerRefundId, $idempotencyKey): ?PaymentRefund {
            $refund = $this->record(
                payment: $payment,
                amount: $amount,
                providerRefundId: $providerRefundId,
                idempotencyKey: $idempotencyKey,
            );

            if (! $refund instanceof PaymentRefund) {
                return null;
            }

            $this->recordRefundCharge->handle(user: $payment->user, refund: $refund);

            return $refund;
        });

        if (! $refund instanceof PaymentRefund) {
            return null;
        }

        $this->logger->warning(message: 'Возврат со стороны ЮKassa применён к балансу.', context: [
            'refund_id' => $refund->id,
            'payment_id' => $payment->id,
            'user_id' => $payment->user_id,
            'provider_refund_id' => $providerRefundId,
            'amount' => $amount,
        ]);

        return $refund;
    }

    /**
     * Подтверждённая запись возврата. Повторный вызов с тем же ключом второй
     * записи не создаёт, а возврат, уже известный по идентификатору
     * провайдера, заводить нечего: его судьбу решает применение состояния.
     */
    private function record(
        Payment $payment,
        int $amount,
        string $providerRefundId,
        string $idempotencyKey,
    ): ?PaymentRefund {
        $knownByKey = PaymentRefund::query()
            ->where(column: 'idempotency_key', operator: '=', value: $idempotencyKey)
            ->exists();

        if ($knownByKey) {
            return null;
        }

        $knownByProvider = PaymentRefund::query()
            ->where(column: 'provider_refund_id', operator: '=', value: $providerRefundId)
            ->exists();

        if ($knownByProvider) {
            return null;
        }

        $refund = new PaymentRefund;
        $refund->payment_id = $payment->id;
        $refund->amount = $amount;
        $refund->payout_amount = $amount;
        $refund->fee_amount = 0;
        $refund->status = RefundStatus::Succeeded;
        $refund->origin = RefundOrigin::ProviderDashboard;
        $refund->idempotency_key = $idempotencyKey;
        $refund->provider_refund_id = $providerRefundId;
        $refund->succeeded_at = now();
        $refund->save();

        return $refund;
    }
}

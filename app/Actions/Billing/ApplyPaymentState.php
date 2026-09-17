<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\PaymentStateData;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Применение состояния платежа, полученного от провайдера. Единственное место,
 * где подтверждённая оплата двигает баланс: к нему сходятся все три пути
 * подтверждения — возврат пользователя с оплаты, уведомление провайдера
 * и фоновая досверка. Платёж, уже вышедший из ожидания, применение пропускает,
 * поэтому повтор по одному платежу зачисляет ровно один раз.
 */
final class ApplyPaymentState
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly CreditBalance $creditBalance,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Возвращает платёж в состоянии, в котором он остался после применения,
     * или `null`, если платежа уже нет.
     */
    public function handle(int $paymentId, PaymentStateData $state): ?Payment
    {
        return $this->connection->transaction(function () use ($paymentId, $state): ?Payment {
            $payment = Payment::query()->whereKey($paymentId)->lockForUpdate()->first();

            if (! $payment instanceof Payment) {
                return null;
            }

            if (! $payment->isPending() || ! $state->isProviderAvailable) {
                return $payment;
            }

            return match ($state->status) {
                PaymentStatus::Paid => $this->applyPaid(payment: $payment, state: $state),
                PaymentStatus::Canceled => $this->cancel(payment: $payment, reason: $state->cancellationReason),
                default => $this->keepWaiting($payment),
            };
        });
    }

    /**
     * Оплата подтверждена: платёж закрывается, и зачисление уходит в журнал
     * тем же ключом идемпотентности, что у платежа.
     */
    private function applyPaid(Payment $payment, PaymentStateData $state): Payment
    {
        $paidAmount = $state->paidAmount ?? $payment->amount;

        if ($paidAmount !== $payment->amount) {
            $this->logger->warning(message: 'Фактически оплаченная сумма разошлась с запрошенной.', context: [
                'payment_id' => $payment->id,
                'provider_payment_id' => $payment->provider_payment_id,
                'user_id' => $payment->user_id,
                'requested_amount' => $payment->amount,
                'paid_amount' => $paidAmount,
            ]);
        }

        $payment->amount = $paidAmount;
        $payment->provider_fee = $this->providerFeeOf(paidAmount: $paidAmount, incomeAmount: $state->incomeAmount);
        $payment->status = PaymentStatus::Paid;
        $payment->paid_at = now();
        $payment->save();

        $this->creditBalance->handle(
            user: $payment->user,
            amount: $paidAmount,
            idempotencyKey: $payment->idempotency_key,
            subject: $payment,
        );

        return $payment;
    }

    /**
     * Фактическая комиссия провайдера: разница между оплаченным и полученным
     * магазином. Её не считают по ставке — провайдер называет полученное сам,
     * вместе с НДС на свою комиссию. Ответ без полученного оставляет комиссию
     * неизвестной: её дозапросит расчёт потолка возврата.
     */
    private function providerFeeOf(int $paidAmount, ?int $incomeAmount): ?int
    {
        if ($incomeAmount === null || $incomeAmount > $paidAmount) {
            return null;
        }

        return $paidAmount - $incomeAmount;
    }

    /**
     * Оплата не состоялась: баланс не двигается, причина сохраняется.
     */
    private function cancel(Payment $payment, ?string $reason): Payment
    {
        $payment->status = PaymentStatus::Canceled;
        $payment->cancellation_reason = $reason;
        $payment->save();

        return $payment;
    }

    /**
     * Оплата ещё не подтверждена. Ничего не меняется, пока платёж не вышел
     * за предельный срок ожидания: такой закрывается отменой по сроку, иначе
     * брошенный платёж опрашивался бы сутки.
     */
    private function keepWaiting(Payment $payment): Payment
    {
        $lifetimeMinutes = $this->config->integer('billing.payment_lifetime_minutes');

        if (! $payment->hasOutlivedLifetime($lifetimeMinutes)) {
            return $payment;
        }

        $this->logger->warning(message: 'Платёж закрыт по истечении предельного срока ожидания.', context: [
            'payment_id' => $payment->id,
            'provider_payment_id' => $payment->provider_payment_id,
            'user_id' => $payment->user_id,
            'amount' => $payment->amount,
            'lifetime_minutes' => $lifetimeMinutes,
        ]);

        return $this->cancel(payment: $payment, reason: Payment::EXPIRED_CANCELLATION_REASON);
    }
}

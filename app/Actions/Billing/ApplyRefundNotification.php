<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\RefundStatus;
use App\Integrations\Contracts\PaymentProvider;
use App\Models\Payment;
use App\Models\PaymentRefund;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Уведомление провайдера об исполненном возврате. Телу уведомления приложение
 * не доверяет: из него берётся только идентификатор возврата, а состояние
 * спрашивается у API отдельным запросом — как и у платежа.
 *
 * Возврат, который приложение начинало само, доходит до обычного применения
 * состояния. Возврат, которого приложение не знает, сделан на стороне
 * провайдера: по ответу находится платёж, и возврат заводится подтверждённой
 * записью со списанием возвращённой суммы.
 */
final class ApplyRefundNotification
{
    use AsAction;

    /** Начало ключа возврата, заведённого по уведомлению провайдера. */
    private const string IDEMPOTENCY_KEY_PREFIX = 'refund:provider:';

    public function __construct(
        private readonly PaymentProvider $paymentProvider,
        private readonly ApplyRefundState $applyRefundState,
        private readonly ReflectProviderRefund $reflectProviderRefund,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Возвращает `false`, если состояние возврата узнать не удалось или свой
     * возврат по этому платежу ещё не получил идентификатор: такое уведомление
     * провайдер повторит. Во всех остальных случаях — `true`: повтор по чужому
     * возврату ничего не изменит.
     */
    public function handle(string $providerRefundId): bool
    {
        $state = $this->paymentProvider->refundState($providerRefundId);

        if (! $state->isProviderAvailable) {
            $this->logger->error(message: 'Уведомление о возврате не применено: состояние узнать не удалось.', context: [
                'provider_refund_id' => $providerRefundId,
            ]);

            return false;
        }

        $refund = PaymentRefund::query()
            ->where(column: 'provider_refund_id', operator: '=', value: $providerRefundId)
            ->first();

        if ($refund instanceof PaymentRefund) {
            $this->applyRefundState->handle(refundId: $refund->id, state: $state);

            return true;
        }

        if ($state->status !== RefundStatus::Succeeded || $state->providerPaymentId === null || $state->amount === null) {
            return true;
        }

        $payment = Payment::query()
            ->where(column: 'provider_payment_id', operator: '=', value: $state->providerPaymentId)
            ->first();

        if (! $payment instanceof Payment) {
            $this->logger->warning(message: 'Уведомление о возврате пришло по платежу, которого нет.', context: [
                'provider_refund_id' => $providerRefundId,
                'provider_payment_id' => $state->providerPaymentId,
            ]);

            return true;
        }

        if ($this->hasUnsentRefund($payment)) {
            $this->reportPostponedNotification(payment: $payment, providerRefundId: $providerRefundId);

            return false;
        }

        $this->reflectProviderRefund->handle(
            payment: $payment,
            amount: $state->amount,
            providerRefundId: $providerRefundId,
            idempotencyKey: self::IDEMPOTENCY_KEY_PREFIX.$providerRefundId,
        );

        return true;
    }

    /**
     * Есть ли по платежу собственный возврат в ожидании, который до провайдера
     * ещё не дошёл. Идентификатора у такого возврата нет, поэтому уведомление
     * не узнаёт в нём свой и завело бы вторую запись со вторым списанием.
     * Сопоставить его с пришедшим возвратом по платежу и сумме нельзя: суммы
     * сходятся у разных событий, и своя незавершённая операция была бы принята
     * за чужую.
     */
    private function hasUnsentRefund(Payment $payment): bool
    {
        return PaymentRefund::query()
            ->where(column: 'payment_id', operator: '=', value: $payment->id)
            ->where(column: 'status', operator: '=', value: RefundStatus::Pending)
            ->whereNull('provider_refund_id')
            ->exists();
    }

    /**
     * Уведомление отложено до следующей доставки. Сторож досылки повторит
     * создание возврата тем же ключом идемпотентности, провайдер вернёт по нему
     * тот же возврат, идентификатор попадёт в нашу запись — и следующее
     * уведомление найдёт её обычным поиском по идентификатору.
     */
    private function reportPostponedNotification(Payment $payment, string $providerRefundId): void
    {
        $this->logger->warning(message: 'Уведомление о возврате отложено: свой возврат по платежу ещё без идентификатора.', context: [
            'provider_refund_id' => $providerRefundId,
            'payment_id' => $payment->id,
            'user_id' => $payment->user_id,
        ]);
    }
}

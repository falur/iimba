<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\PaymentCreationData;
use App\Data\Billing\TopUpStartResultData;
use App\Enums\PaymentStatus;
use App\Integrations\Contracts\PaymentProvider;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Запуск пополнения баланса. Платёж заводится в ожидании ещё до обращения
 * к провайдеру: свой ключ идемпотентности нужен самому запросу создания,
 * а платёж, о котором провайдер не ответил, иначе остался бы незаписанным.
 * Баланс здесь не двигается — его двигает только применение подтверждённого
 * состояния платежа.
 */
final class StartTopUp
{
    use AsAction;

    /** Описание платежа; оно же — название единственной позиции кассового чека. */
    private const string DESCRIPTION = 'Пополнение баланса';

    public function __construct(private readonly PaymentProvider $paymentProvider) {}

    public function handle(User $user, int $amount): TopUpStartResultData
    {
        $payment = new Payment;
        $payment->user_id = $user->id;
        $payment->amount = $amount;
        $payment->status = PaymentStatus::Pending;
        $payment->idempotency_key = 'topup:'.Str::uuid()->toString();
        $payment->save();

        $result = $this->paymentProvider->createPayment(new PaymentCreationData(
            amount: $amount,
            description: self::DESCRIPTION,
            returnUrl: route(name: 'transactions', parameters: ['payment' => $payment->id]),
            receiptEmail: $user->email,
            idempotencyKey: $payment->idempotency_key,
        ));

        if (! $result->isProviderAvailable || $result->confirmationUrl === null) {
            return $this->cancel($payment);
        }

        $payment->provider_payment_id = $result->providerPaymentId;
        $payment->confirmation_url = $result->confirmationUrl;
        $payment->save();

        return TopUpStartResultData::started(
            paymentId: $payment->id,
            confirmationUrl: $result->confirmationUrl,
        );
    }

    /**
     * Провайдер платёж не завёл: закрываем его отменой сразу, чтобы досверка
     * не опрашивала платёж, которого у провайдера нет.
     */
    private function cancel(Payment $payment): TopUpStartResultData
    {
        $payment->status = PaymentStatus::Canceled;
        $payment->cancellation_reason = Payment::PROVIDER_UNAVAILABLE_CANCELLATION_REASON;
        $payment->save();

        return TopUpStartResultData::providerUnavailable($payment->id);
    }
}

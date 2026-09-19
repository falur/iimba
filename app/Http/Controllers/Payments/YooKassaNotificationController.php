<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payments;

use App\Actions\Billing\ApplyPaymentState;
use App\Actions\Billing\ApplyRefundNotification;
use App\Http\Controllers\Controller;
use App\Integrations\Contracts\PaymentProvider;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

/**
 * Уведомление провайдера о платеже или возврате. Не Livewire-страница, поэтому
 * обычный контроллер. Из тела берутся только вид события и идентификатор его
 * предмета: подписи у уведомления нет, поэтому фактическое состояние
 * спрашивается у API провайдера отдельным запросом.
 */
final class YooKassaNotificationController extends Controller
{
    /** Начало имени события платежа: оплата, отмена, ожидание подтверждения. */
    private const string PAYMENT_EVENT_PREFIX = 'payment.';

    /** Событие исполненного возврата — единственное возвратное, которое шлёт провайдер. */
    private const string REFUND_SUCCEEDED_EVENT = 'refund.succeeded';

    public function __construct(
        private readonly PaymentProvider $paymentProvider,
        private readonly ApplyPaymentState $applyPaymentState,
        private readonly ApplyRefundNotification $applyRefundNotification,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(Request $request): Response
    {
        $event = $request->string('event')->trim()->toString();
        $objectId = $request->string('object.id')->trim()->toString();

        if ($objectId === '') {
            return $this->accepted();
        }

        if ($event === self::REFUND_SUCCEEDED_EVENT) {
            return $this->applyRefundNotification->handle($objectId)
                ? $this->accepted()
                : $this->retryLater();
        }

        if (! str_starts_with(haystack: $event, needle: self::PAYMENT_EVENT_PREFIX)) {
            return $this->accepted();
        }

        return $this->applyPayment($objectId);
    }

    /**
     * Событие платежа: состояние спрашивается у API и применяется тем же
     * путём, что и остальные два пути подтверждения.
     */
    private function applyPayment(string $providerPaymentId): Response
    {
        $payment = Payment::query()
            ->where(column: 'provider_payment_id', operator: '=', value: $providerPaymentId)
            ->first();

        if (! $payment instanceof Payment || ! $payment->isPending()) {
            return $this->accepted();
        }

        $state = $this->paymentProvider->paymentState($providerPaymentId);

        if (! $state->isProviderAvailable) {
            $this->logger->error(message: 'Уведомление о платеже не применено: состояние узнать не удалось.', context: [
                'payment_id' => $payment->id,
                'provider_payment_id' => $providerPaymentId,
                'user_id' => $payment->user_id,
            ]);

            return $this->retryLater();
        }

        $this->applyPaymentState->handle(paymentId: $payment->id, state: $state);

        return $this->accepted();
    }

    /**
     * Уведомление принято: повторять его не нужно. Ответ один и на применённое
     * состояние, и на неизвестный платёж, и на чужое событие — повтор ничего
     * не изменит.
     */
    private function accepted(): Response
    {
        return response()->noContent();
    }

    /**
     * Состояние узнать не удалось: по такому ответу провайдер повторит
     * уведомление — он повторяет сутки.
     */
    private function retryLater(): Response
    {
        return response()->noContent(status: HttpStatus::HTTP_BAD_GATEWAY);
    }
}

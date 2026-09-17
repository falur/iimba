<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payments;

use App\Actions\Billing\ApplyPaymentState;
use App\Http\Controllers\Controller;
use App\Integrations\Contracts\PaymentProvider;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

/**
 * Уведомление провайдера об оплате или отмене платежа. Не Livewire-страница,
 * поэтому обычный контроллер. Из тела берётся только идентификатор платежа:
 * подписи у уведомления нет, поэтому фактическое состояние спрашивается
 * у API провайдера отдельным запросом.
 */
final class YooKassaNotificationController extends Controller
{
    public function __construct(
        private readonly PaymentProvider $paymentProvider,
        private readonly ApplyPaymentState $applyPaymentState,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(Request $request): Response
    {
        $providerPaymentId = $request->string('object.id')->trim()->toString();

        if ($providerPaymentId === '') {
            return $this->accepted();
        }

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

            return response()->noContent(status: HttpStatus::HTTP_BAD_GATEWAY);
        }

        $this->applyPaymentState->handle(paymentId: $payment->id, state: $state);

        return $this->accepted();
    }

    /**
     * Уведомление принято: повторять его не нужно. Ответ один и на применённое
     * состояние, и на неизвестный платёж — повтор по чужому платежу ничего
     * не изменит.
     */
    private function accepted(): Response
    {
        return response()->noContent();
    }
}

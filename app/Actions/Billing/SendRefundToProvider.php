<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\RefundCreationData;
use App\Data\Billing\RefundStateData;
use App\Enums\QueueName;
use App\Enums\RefundStatus;
use App\Integrations\Contracts\PaymentProvider;
use App\Models\Payment;
use App\Models\PaymentRefund;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Psr\Log\LoggerInterface;

/**
 * Отправка заведённого возврата провайдеру. Живёт задачей очереди, а не
 * действием администратора: обращений здесь столько же, сколько долей
 * в раскладке, и обход провайдера в запросе пользователя означал бы, что
 * оборвавшийся запрос оставит часть возвратов навсегда замороженными.
 *
 * Возврат читается по идентификатору: между постановкой задачи и её работой
 * состояние записи могло измениться. Вышедший из ожидания возврат задача
 * пропускает, поэтому повтор по одному возврату второго запроса не делает.
 * Запрос уходит с ключом идемпотентности возврата, и повторная отправка тем же
 * ключом возвращает уже созданный у провайдера возврат вместо второго.
 *
 * Отмену возврата ставит только подтверждённый вердикт провайдера: разобранный
 * ответ с состоянием «отменён» и причиной. Так провайдер и отвечает на отказ
 * в возврате — нехватка средств на счёте магазина, истёкший срок платежа,
 * неподдерживаемый способ оплаты, отклонение банком. Любой другой исход
 * запроса — обрыв соединения, таймаут, ошибка запроса, ошибка на стороне
 * провайдера, непонятный ответ — означает «исход неизвестен»: возврат мог быть
 * создан, и снятое удержание означало бы, что деньги пользователю ушли,
 * а баланс не уменьшился. Такой возврат остаётся в ожидании, а повторяет
 * отправку сторож `refunds:resend-unsent` тем же ключом идемпотентности.
 */
final class SendRefundToProvider
{
    use AsAction;

    /** Срок задачи: длиннее таймаута запроса создания возврата. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 60;

    /** Описание возврата для провайдера. */
    private const string DESCRIPTION = 'Возврат неиспользованного остатка';

    /** Название единственной позиции чека возврата: то же, что и у платежа. */
    private const string RECEIPT_ITEM_DESCRIPTION = 'Пополнение баланса';

    public function __construct(
        private readonly PaymentProvider $paymentProvider,
        private readonly ApplyRefundState $applyRefundState,
        private readonly ConnectionInterface $connection,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Возвращает признак того, что провайдер возврат принял.
     */
    public function handle(int $refundId): bool
    {
        $refund = PaymentRefund::query()->whereKey($refundId)->first();

        if (! $refund instanceof PaymentRefund || ! $refund->isPending()) {
            return false;
        }

        $payment = $refund->payment;

        if ($payment->provider_payment_id === null) {
            $this->reportUnsendableRefund(refund: $refund, payment: $payment);

            return false;
        }

        $result = $this->paymentProvider->createRefund(new RefundCreationData(
            providerPaymentId: $payment->provider_payment_id,
            amount: $refund->payout_amount,
            description: self::DESCRIPTION,
            receiptItemDescription: self::RECEIPT_ITEM_DESCRIPTION,
            receiptEmail: $payment->user->email,
            idempotencyKey: $refund->idempotency_key,
        ));

        if (! $result->isProviderAvailable || $result->providerRefundId === null || $result->status === null) {
            return false;
        }

        $isRemembered = $this->rememberProviderRefund(
            refund: $refund,
            providerRefundId: $result->providerRefundId,
            status: $result->status,
        );

        if (! $isRemembered) {
            return false;
        }

        $this->applyRefundState->handle(
            refundId: $refund->id,
            state: $this->stateOf(
                status: $result->status,
                cancellationReason: $result->cancellationReason,
                payment: $payment,
                refund: $refund,
            ),
        );

        return true;
    }

    /**
     * Сохранение идентификатора возврата у провайдера. Идёт транзакцией
     * под блокировкой записи и с перепроверкой её состояния: пока запрос был
     * в пути, администратор мог снять возврат с ожидания как не дошедший
     * до провайдера — а он дошёл.
     *
     * Принятый провайдером возврат — ответ с состоянием «в ожидании»
     * или «исполнен» — отыгрывает такую отмену назад: запись снова ждёт
     * исполнения, собственная причина отмены стирается, а списание проходит
     * обычным применением состояния. Замороженные средства заново
     * не создаются: удержание вернулось на баланс в момент отмены, поэтому
     * баланс может уйти в минус — тот же исход, что и у возврата, сделанного
     * в кабинете провайдера. Вердикт «отменён» отыгрывать нечего: отменённый
     * администратором возврат остаётся отменённым.
     *
     * Возвращает признак того, что идентификатор записан.
     */
    private function rememberProviderRefund(PaymentRefund $refund, string $providerRefundId, RefundStatus $status): bool
    {
        try {
            $isCancellationRevoked = $this->connection->transaction(function () use ($refund, $providerRefundId, $status): bool {
                $stored = PaymentRefund::query()->whereKey($refund->id)->lockForUpdate()->first();

                if (! $stored instanceof PaymentRefund) {
                    return false;
                }

                $isCancellationRevoked = $this->isLateCancellation(refund: $stored, status: $status);

                if ($isCancellationRevoked) {
                    $stored->status = RefundStatus::Pending;
                    $stored->cancellation_reason = null;
                }

                $stored->provider_refund_id = $providerRefundId;
                $stored->save();

                return $isCancellationRevoked;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->reportOccupiedProviderRefund(
                refund: $refund,
                providerRefundId: $providerRefundId,
                exception: $exception,
            );

            return false;
        }

        if ($isCancellationRevoked) {
            $this->reportLateCancellation(refund: $refund, providerRefundId: $providerRefundId);
        }

        return true;
    }

    /**
     * Возврат сняли с ожидания решением администратора, пока запрос был в пути,
     * а провайдер его принял. Собственная причина отмены отличает это решение
     * от вердикта провайдера, и других способов выйти из ожидания у возврата
     * без идентификатора нет: досверка его не опрашивает, а уведомление
     * не находит.
     */
    private function isLateCancellation(PaymentRefund $refund, RefundStatus $status): bool
    {
        return $refund->status === RefundStatus::Canceled
            && $refund->cancellation_reason === PaymentRefund::ADMINISTRATOR_CANCELLATION_REASON
            && $status !== RefundStatus::Canceled;
    }

    /**
     * Решение администратора не сработало: запрос уже дошёл до провайдера,
     * и деньги пользователю уйдут. Уходит ошибкой — отмену пришлось отыграть
     * назад, а баланс уменьшится вслед за подтверждением возврата.
     */
    private function reportLateCancellation(PaymentRefund $refund, string $providerRefundId): void
    {
        $this->logger->error(message: 'Отмена возврата не сработала: запрос уже дошёл до провайдера.', context: [
            'refund_id' => $refund->id,
            'payment_id' => $refund->payment_id,
            'provider_refund_id' => $providerRefundId,
            'amount' => $refund->amount,
        ]);
    }

    /**
     * Идентификатор возврата, названный провайдером, занят другой записью:
     * тот же возврат приложение уже отразило по уведомлению. Состояние
     * по этой записи не применяется — оно относится к чужой, — а обход
     * сторожа досылки продолжается со следующего возврата.
     */
    private function reportOccupiedProviderRefund(
        PaymentRefund $refund,
        string $providerRefundId,
        UniqueConstraintViolationException $exception,
    ): void {
        $this->logger->error(message: 'Возврат не отправлен: идентификатор возврата занят другой записью.', context: [
            'refund_id' => $refund->id,
            'payment_id' => $refund->payment_id,
            'provider_refund_id' => $providerRefundId,
            'reason' => $exception->getMessage(),
        ]);
    }

    /**
     * Отправлять возврат некуда: у платежа нет идентификатора у провайдера.
     * Состояние это недостижимое — оплаченным платёж делает применение
     * состояния, пришедшего запросом по этому же идентификатору, а раскладка
     * берёт только оплаченные платежи, — поэтому оно и уходит в журнал
     * ошибкой. Отмена возврата сюда не приходит: её ставит только вердикт
     * провайдера, и исключений из этого правила нет.
     */
    private function reportUnsendableRefund(PaymentRefund $refund, Payment $payment): void
    {
        $this->logger->error(message: 'Возврат не отправлен: у платежа нет идентификатора у провайдера.', context: [
            'refund_id' => $refund->id,
            'payment_id' => $payment->id,
            'amount' => $refund->amount,
        ]);
    }

    /**
     * Состояние, пришедшее в ответе на создание возврата. Ответу провайдера
     * как источнику состояния приложение не доверяет только в части сумм:
     * платёж и выплата здесь известны из собственной записи. Причину отказа
     * называет сам провайдер, и без неё администратор видел бы «Отменён»
     * с пустой причиной ровно в самых частых случаях отказа.
     */
    private function stateOf(
        RefundStatus $status,
        ?string $cancellationReason,
        Payment $payment,
        PaymentRefund $refund,
    ): RefundStateData {
        $providerPaymentId = (string) $payment->provider_payment_id;

        return match ($status) {
            RefundStatus::Succeeded => RefundStateData::succeeded(
                providerPaymentId: $providerPaymentId,
                amount: $refund->payout_amount,
            ),
            RefundStatus::Canceled => RefundStateData::canceled(
                providerPaymentId: $providerPaymentId,
                amount: $refund->payout_amount,
                cancellationReason: $cancellationReason,
            ),
            RefundStatus::Pending => RefundStateData::pending(
                providerPaymentId: $providerPaymentId,
                amount: $refund->payout_amount,
            ),
        };
    }

    /**
     * Поставить отправку возврата в очередь. Постановка ждёт коммита
     * транзакции запуска: задача читает возврат по идентификатору, и начни
     * она работу раньше, записи возвратов и удержания под них ещё не были бы
     * видны, а откат запуска отправил бы деньги по несуществующему возврату.
     */
    public function dispatchJob(int $refundId): void
    {
        self::dispatch($refundId)->afterCommit();
    }

    /**
     * Очередь `default`: работа денежного контура ни к одному
     * из медиа-доменов не принадлежит. Повторных попыток нет: оборвавшуюся
     * отправку подбирает сторож `refunds:resend-unsent`, и делает он это тем же
     * ключом идемпотентности.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Default->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    public function asJob(int $refundId): void
    {
        $this->handle($refundId);
    }
}

<?php

declare(strict_types=1);

namespace App\Integrations\YooKassa;

use App\Data\Billing\PaymentCreationData;
use App\Data\Billing\PaymentCreationResultData;
use App\Data\Billing\PaymentStateData;
use App\Data\Billing\RefundCreationData;
use App\Data\Billing\RefundCreationResultData;
use App\Data\Billing\RefundStateData;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Integrations\Contracts\PaymentProvider;
use App\Support\Money;
use Illuminate\Config\Repository as Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Psr\Log\LoggerInterface;

/**
 * Реализация платёжного контракта для ЮKassa. Единственное место, знающее о её
 * протоколе, путях и единицах. Наружу уходят сумма платежа и адрес почты
 * получателя чека — без них кассовый чек невозможен; ни имени, ни
 * идентификатора пользователя, ни сведений о балансе в запросе нет. Запрос идёт
 * напрямую, минуя прокси: и ЮKassa, и приложение находятся в РФ.
 */
final class YooKassaPaymentProvider implements PaymentProvider
{
    /** Валюта платежа: приложение ведёт расчёты только в рублях. */
    private const string CURRENCY = 'RUB';

    /** Предмет расчёта позиции чека: доступ к сервису — услуга. */
    private const string PAYMENT_SUBJECT = 'service';

    /** Способ расчёта позиции чека: услуга оказана в момент зачисления оплаты. */
    private const string PAYMENT_MODE = 'full_payment';

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function createPayment(PaymentCreationData $request): PaymentCreationResultData
    {
        try {
            $response = $this->request(timeout: 'create')
                ->withHeaders(['Idempotence-Key' => $request->idempotencyKey])
                ->post(url: $this->endpoint('payments'), data: $this->creationBody($request));
        } catch (ConnectionException) {
            $this->logger->error(message: 'Платёж не создан: провайдер недоступен.', context: [
                'idempotency_key' => $request->idempotencyKey,
                'amount' => $request->amount,
            ]);

            return PaymentCreationResultData::providerUnavailable();
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Провайдер ответил ошибкой на создание платежа.', context: [
                'idempotency_key' => $request->idempotencyKey,
                'amount' => $request->amount,
                'status' => $response->status(),
            ]);

            return PaymentCreationResultData::providerUnavailable();
        }

        $payload = $response->json();
        $providerPaymentId = $this->stringOf(payload: $payload, key: 'id');
        $status = $this->statusOf($this->stringOf(payload: $payload, key: 'status'));

        if ($providerPaymentId === null || ! $status instanceof PaymentStatus) {
            $this->logger->error(message: 'Провайдер вернул непонятный ответ на создание платежа.', context: [
                'idempotency_key' => $request->idempotencyKey,
                'amount' => $request->amount,
            ]);

            return PaymentCreationResultData::providerUnavailable();
        }

        return PaymentCreationResultData::created(
            providerPaymentId: $providerPaymentId,
            status: $status,
            confirmationUrl: $this->confirmationUrlOf($payload),
        );
    }

    public function paymentState(string $providerPaymentId): PaymentStateData
    {
        try {
            $response = $this->request(timeout: 'state')
                ->get($this->endpoint('payments/'.$providerPaymentId));
        } catch (ConnectionException) {
            $this->logger->error(message: 'Состояние платежа не получено: провайдер недоступен.', context: [
                'provider_payment_id' => $providerPaymentId,
            ]);

            return PaymentStateData::providerUnavailable();
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Провайдер ответил ошибкой на запрос состояния платежа.', context: [
                'provider_payment_id' => $providerPaymentId,
                'status' => $response->status(),
            ]);

            return PaymentStateData::providerUnavailable();
        }

        $payload = $response->json();
        $status = $this->statusOf($this->stringOf(payload: $payload, key: 'status'));

        if (! $status instanceof PaymentStatus) {
            $this->logger->error(message: 'Провайдер вернул неизвестное состояние платежа.', context: [
                'provider_payment_id' => $providerPaymentId,
            ]);

            return PaymentStateData::providerUnavailable();
        }

        return match ($status) {
            PaymentStatus::Paid => $this->paidState(payload: $payload, providerPaymentId: $providerPaymentId),
            PaymentStatus::Canceled => PaymentStateData::canceled($this->cancellationReasonOf($payload)),
            PaymentStatus::Pending => PaymentStateData::pending(),
        };
    }

    public function createRefund(RefundCreationData $request): RefundCreationResultData
    {
        try {
            $response = $this->request(timeout: 'create')
                ->withHeaders(['Idempotence-Key' => $request->idempotencyKey])
                ->post(url: $this->endpoint('refunds'), data: $this->refundCreationBody($request));
        } catch (ConnectionException) {
            $this->logger->error(message: 'Возврат не создан: провайдер недоступен.', context: [
                'idempotency_key' => $request->idempotencyKey,
                'provider_payment_id' => $request->providerPaymentId,
                'amount' => $request->amount,
            ]);

            return RefundCreationResultData::providerUnavailable();
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Провайдер ответил ошибкой на создание возврата.', context: [
                'idempotency_key' => $request->idempotencyKey,
                'provider_payment_id' => $request->providerPaymentId,
                'amount' => $request->amount,
                'status' => $response->status(),
            ]);

            return RefundCreationResultData::providerUnavailable();
        }

        $payload = $response->json();
        $providerRefundId = $this->stringOf(payload: $payload, key: 'id');
        $status = $this->refundStatusOf($this->stringOf(payload: $payload, key: 'status'));

        if ($providerRefundId === null || ! $status instanceof RefundStatus) {
            $this->logger->error(message: 'Провайдер вернул непонятный ответ на создание возврата.', context: [
                'idempotency_key' => $request->idempotencyKey,
                'provider_payment_id' => $request->providerPaymentId,
                'amount' => $request->amount,
            ]);

            return RefundCreationResultData::providerUnavailable();
        }

        return RefundCreationResultData::created(
            providerRefundId: $providerRefundId,
            status: $status,
            cancellationReason: $this->cancellationReasonOf($payload),
        );
    }

    public function refundState(string $providerRefundId): RefundStateData
    {
        try {
            $response = $this->request(timeout: 'state')
                ->get($this->endpoint('refunds/'.$providerRefundId));
        } catch (ConnectionException) {
            $this->logger->error(message: 'Состояние возврата не получено: провайдер недоступен.', context: [
                'provider_refund_id' => $providerRefundId,
            ]);

            return RefundStateData::providerUnavailable();
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Провайдер ответил ошибкой на запрос состояния возврата.', context: [
                'provider_refund_id' => $providerRefundId,
                'status' => $response->status(),
            ]);

            return RefundStateData::providerUnavailable();
        }

        $payload = $response->json();
        $status = $this->refundStatusOf($this->stringOf(payload: $payload, key: 'status'));

        if (! $status instanceof RefundStatus) {
            $this->logger->error(message: 'Провайдер вернул неизвестное состояние возврата.', context: [
                'provider_refund_id' => $providerRefundId,
            ]);

            return RefundStateData::providerUnavailable();
        }

        $providerPaymentId = $this->stringOf(payload: $payload, key: 'payment_id');
        $amount = $this->amountOf(payload: $payload, key: 'amount');

        return match ($status) {
            RefundStatus::Succeeded => $this->succeededRefundState(
                providerRefundId: $providerRefundId,
                providerPaymentId: $providerPaymentId,
                amount: $amount,
            ),
            RefundStatus::Canceled => RefundStateData::canceled(
                providerPaymentId: $providerPaymentId,
                amount: $amount,
                cancellationReason: $this->cancellationReasonOf($payload),
            ),
            RefundStatus::Pending => RefundStateData::pending(
                providerPaymentId: $providerPaymentId,
                amount: $amount,
            ),
        };
    }

    /**
     * Исполненный возврат. По платежу и сумме приложение находит и заводит
     * возврат, начатый на стороне провайдера, поэтому ответ без них
     * состоянием не становится: списывать непонятую сумму нельзя,
     * а следующий опрос спросит заново.
     */
    private function succeededRefundState(
        string $providerRefundId,
        ?string $providerPaymentId,
        ?int $amount,
    ): RefundStateData {
        if ($providerPaymentId === null || $amount === null) {
            $this->logger->error(message: 'Провайдер не назвал платёж или сумму исполненного возврата.', context: [
                'provider_refund_id' => $providerRefundId,
            ]);

            return RefundStateData::providerUnavailable();
        }

        return RefundStateData::succeeded(providerPaymentId: $providerPaymentId, amount: $amount);
    }

    /**
     * Подтверждённая оплата с фактически оплаченной суммой. Ответ, в котором
     * суммы нет или она нечитаема, состоянием не становится: зачислять
     * непонятую сумму нельзя, а следующий опрос спросит заново. Полученное
     * магазином необязательно: оно даёт фактическую комиссию провайдера,
     * и без него платёж остаётся применимым к балансу.
     */
    private function paidState(mixed $payload, string $providerPaymentId): PaymentStateData
    {
        $paidAmount = $this->amountOf(payload: $payload, key: 'amount');

        if ($paidAmount === null) {
            $this->logger->error(message: 'Провайдер не назвал сумму подтверждённого платежа.', context: [
                'provider_payment_id' => $providerPaymentId,
            ]);

            return PaymentStateData::providerUnavailable();
        }

        return PaymentStateData::paid(
            paidAmount: $paidAmount,
            incomeAmount: $this->amountOf(payload: $payload, key: 'income_amount'),
        );
    }

    /**
     * Тело запроса создания возврата. Сумма уходит рублёвой строкой, платёж
     * возврата обязателен: возврата вне платежа в приёме платежей нет. Чек
     * передаётся всегда — при частичном возврате он обязателен, — а признак
     * «возврат прихода» провайдер ставит сам.
     *
     * @return array<string, mixed>
     */
    private function refundCreationBody(RefundCreationData $request): array
    {
        $amount = [
            'value' => Money::toRublesString($request->amount),
            'currency' => self::CURRENCY,
        ];

        return [
            'payment_id' => $request->providerPaymentId,
            'amount' => $amount,
            'description' => $request->description,
            'receipt' => [
                'customer' => [
                    'email' => $request->receiptEmail,
                ],
                'items' => [
                    [
                        'description' => $request->receiptItemDescription,
                        'quantity' => '1',
                        'amount' => $amount,
                        'vat_code' => $this->config->integer('yookassa.vat_code'),
                        'payment_subject' => self::PAYMENT_SUBJECT,
                        'payment_mode' => self::PAYMENT_MODE,
                    ],
                ],
            ],
        ];
    }

    /**
     * Тело запроса создания платежа. Сумма уходит рублёвой строкой, списание
     * одноэтапное, подтверждение — переадресацией на страницу оплаты.
     * Чек несёт одну позицию на ту же сумму: пополнение баланса — это оплата
     * доступа к сервису, а не аванс за будущие генерации.
     *
     * @return array<string, mixed>
     */
    private function creationBody(PaymentCreationData $request): array
    {
        $amount = [
            'value' => Money::toRublesString($request->amount),
            'currency' => self::CURRENCY,
        ];

        return [
            'amount' => $amount,
            'capture' => true,
            'confirmation' => [
                'type' => 'redirect',
                'return_url' => $request->returnUrl,
            ],
            'description' => $request->description,
            'receipt' => [
                'customer' => [
                    'email' => $request->receiptEmail,
                ],
                'items' => [
                    [
                        'description' => $request->description,
                        'quantity' => '1',
                        'amount' => $amount,
                        'vat_code' => $this->config->integer('yookassa.vat_code'),
                        'payment_subject' => self::PAYMENT_SUBJECT,
                        'payment_mode' => self::PAYMENT_MODE,
                    ],
                ],
            ],
        ];
    }

    /**
     * Состояние провайдера в перечисление приложения. Незнакомое состояние
     * состоянием не считается: применять непонятый ответ к балансу нельзя.
     */
    private function statusOf(?string $status): ?PaymentStatus
    {
        return match ($status) {
            'pending', 'waiting_for_capture' => PaymentStatus::Pending,
            'succeeded' => PaymentStatus::Paid,
            'canceled' => PaymentStatus::Canceled,
            default => null,
        };
    }

    /**
     * Состояние возврата провайдера в перечисление приложения. Незнакомое
     * состояние состоянием не считается: применять непонятый ответ к балансу
     * нельзя.
     */
    private function refundStatusOf(?string $status): ?RefundStatus
    {
        return match ($status) {
            'pending' => RefundStatus::Pending,
            'succeeded' => RefundStatus::Succeeded,
            'canceled' => RefundStatus::Canceled,
            default => null,
        };
    }

    /**
     * Денежная величина ответа в копейках. Провайдер отдаёт их рублёвыми
     * строками во вложенном объекте с валютой.
     */
    private function amountOf(mixed $payload, string $key): ?int
    {
        $amount = is_array($payload) ? ($payload[$key] ?? null) : null;
        $value = $this->stringOf(payload: $amount, key: 'value');

        return $value === null ? null : Money::parseRubles($value);
    }

    /**
     * Причина отмены, названная провайдером. Провайдер называет её не всегда.
     */
    private function cancellationReasonOf(mixed $payload): ?string
    {
        $details = is_array($payload) ? ($payload['cancellation_details'] ?? null) : null;

        return $this->stringOf(payload: $details, key: 'reason');
    }

    /**
     * Адрес страницы оплаты из ответа провайдера.
     */
    private function confirmationUrlOf(mixed $payload): ?string
    {
        $confirmation = is_array($payload) ? ($payload['confirmation'] ?? null) : null;

        return $this->stringOf(payload: $confirmation, key: 'confirmation_url');
    }

    /**
     * Строковое значение ключа ответа: пустая строка значением не считается.
     */
    private function stringOf(mixed $payload, string $key): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        $value = $payload[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Запрос к API провайдера: Basic-аутентификация магазина и явный таймаут.
     */
    private function request(string $timeout): PendingRequest
    {
        return $this->http
            ->withBasicAuth(
                username: $this->config->string('yookassa.shop_id'),
                password: $this->config->string('yookassa.secret_key'),
            )
            ->acceptJson()
            ->timeout($this->config->integer('yookassa.timeouts.'.$timeout));
    }

    private function endpoint(string $path): string
    {
        return rtrim(string: $this->config->string('yookassa.api_url'), characters: '/').'/'.$path;
    }
}

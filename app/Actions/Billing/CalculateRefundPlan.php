<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\RefundablePaymentData;
use App\Data\Billing\RefundAllocationData;
use App\Data\Billing\RefundPlanData;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use Illuminate\Config\Repository as Config;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Потолок возврата и раскладка суммы по платежам. Одна операция на запуск
 * возврата и на подсказки административной части: считать потолок дважды
 * разными правилами значило бы обещать администратору сумму, которую запуск
 * не примет.
 *
 * Считается всё по своей базе и без единого обращения к провайдеру: расчёт
 * стоит на пути отрисовки окна администратора, и запрос наружу превратил бы
 * недоступность провайдера в недоступность раздела. Возврат, сделанный
 * в кабинете провайдера, приходит своим уведомлением и попадает в базу
 * до расчёта, а не во время него.
 *
 * Платежи берутся от свежих к старым: чем старше платёж, тем выше риск отказа
 * эквайера по сроку. Комиссия доли считается от сохранённой комиссии платежа
 * с округлением вверх — расхождение в нашу пользу, — а платёж, комиссия
 * которого не сохранена, в раскладку не попадает вовсе.
 */
final class CalculateRefundPlan
{
    use AsAction;

    public function __construct(
        private readonly Config $config,
    ) {}

    /**
     * Возвращает потолок и, если сумма задана и помещается в него, раскладку
     * этой суммы по платежам.
     */
    public function handle(User $user, int $amount = 0): RefundPlanData
    {
        $availableBalance = $user->availableBalance();
        $refundablePayments = $this->refundablePayments($user);
        $maximumAmount = $this->maximumOf(
            availableBalance: $availableBalance,
            payments: $refundablePayments,
        );

        if ($amount <= 0 || $amount > $maximumAmount) {
            return new RefundPlanData(availableBalance: $availableBalance, maximumAmount: $maximumAmount);
        }

        return RefundPlanData::allocated(
            availableBalance: $availableBalance,
            maximumAmount: $maximumAmount,
            allocations: $this->allocate(amount: $amount, payments: $refundablePayments),
        );
    }

    /**
     * Потолок возврата: наибольшая сумма, которую раскладка покрывает целиком.
     * Считается той же раскладкой, что и запуск, поэтому названный
     * администратору максимум всегда достижим: доля, не прошедшая минимальную
     * сумму возврата провайдера, в потолок не попадает — ни здесь, ни там.
     * Достижим при этом не всякий промежуток до него: сумма, у которой после
     * заполнения целых платежей остаётся хвост меньше минимальной суммы
     * возврата, раскладкой не покрывается, и отказ называет ближайшую
     * достижимую — `RefundPlanData::reachableAmount()`.
     *
     * @param  array<int, RefundablePaymentData>  $payments
     */
    private function maximumOf(int $availableBalance, array $payments): int
    {
        $limit = min(
            max($availableBalance, 0),
            array_sum(array_map(
                static fn (RefundablePaymentData $payment): int => $payment->availableAmount,
                $payments,
            )),
        );

        return array_sum(array_map(
            static fn (RefundAllocationData $allocation): int => $allocation->amount,
            $this->allocate(amount: $limit, payments: $payments),
        ));
    }

    /**
     * Раскладка суммы по платежам от свежих к старым: каждому достаётся
     * минимум из доступного по нему и непокрытой части суммы. Доля, выплата
     * по которой меньше минимальной суммы возврата провайдера, не берётся:
     * такой возврат провайдер не примет.
     *
     * @param  array<int, RefundablePaymentData>  $payments
     * @return array<int, RefundAllocationData>
     */
    private function allocate(int $amount, array $payments): array
    {
        $minimumRefund = $this->config->integer('billing.minimum_refund_kopecks');
        $allocations = [];
        $uncovered = $amount;

        foreach ($payments as $payment) {
            if ($uncovered <= 0) {
                break;
            }

            $share = min($payment->availableAmount, $uncovered);
            $feeAmount = $this->feeOf(share: $share, payment: $payment);
            $payoutAmount = $share - $feeAmount;

            if ($payoutAmount < $minimumRefund) {
                continue;
            }

            $allocations[] = new RefundAllocationData(
                paymentId: $payment->paymentId,
                amount: $share,
                payoutAmount: $payoutAmount,
                feeAmount: $feeAmount,
            );

            $uncovered -= $share;
        }

        return $allocations;
    }

    /**
     * Комиссия провайдера в части доли: она пропорциональна возвращаемой сумме
     * и округляется вверх до копейки.
     */
    private function feeOf(int $share, RefundablePaymentData $payment): int
    {
        return intdiv(num1: $share * $payment->providerFee + $payment->amount - 1, num2: $payment->amount);
    }

    /**
     * Оплаченные платежи пользователя от свежих к старым, по каждому — сколько
     * ещё можно вернуть. Больше, чем платёж принёс, провайдер вернуть
     * не позволит, поэтому доступное по платежу уменьшают все его возвраты,
     * кроме отменённых: возврат в ожидании свою часть платежа уже занял.
     *
     * Возвраты берутся одной загрузкой связи: число платежей на число запросов
     * не влияет. Платёж без сохранённой комиссии отсекает сам запрос — выплату
     * по нему посчитать нечем, а дозапрашивает комиссию отдельная команда.
     *
     * @return array<int, RefundablePaymentData>
     */
    private function refundablePayments(User $user): array
    {
        $payments = Payment::query()
            ->where(column: 'user_id', operator: '=', value: $user->getKey())
            ->where(column: 'status', operator: '=', value: PaymentStatus::Paid)
            ->whereNotNull('provider_fee')
            ->with('refunds')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();

        $refundable = [];

        foreach ($payments as $payment) {
            $providerFee = $payment->provider_fee;
            $availableAmount = $payment->amount - $this->refundedAmountOf($payment);

            if ($providerFee === null || $availableAmount <= 0) {
                continue;
            }

            $refundable[] = new RefundablePaymentData(
                paymentId: $payment->id,
                amount: $payment->amount,
                providerFee: $providerFee,
                availableAmount: $availableAmount,
            );
        }

        return $refundable;
    }

    /**
     * Уже занятое по платежу: сумма списаний по его возвратам, кроме
     * отменённых. Возврат в ожидании считается наравне с подтверждённым —
     * для провайдера он уже занял свою часть платежа, и раскладка, которая
     * его не заметит, отправит по этому платежу заведомо непроходимую долю.
     * Удержание уменьшает доступный остаток баланса, а не доступное
     * по платежу: это разные ограничения, и каждое считается своим.
     */
    private function refundedAmountOf(Payment $payment): int
    {
        return $payment->refunds
            ->filter(static fn (PaymentRefund $refund): bool => $refund->status !== RefundStatus::Canceled)
            ->sum(static fn (PaymentRefund $refund): int => $refund->amount);
    }
}

<?php

declare(strict_types=1);

namespace App\Data\Billing;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Потолок возврата и раскладка запрошенной суммы по платежам. На него
 * опираются и запуск возврата, и подсказки административной части: сумма
 * сверх потолка возврат не запускает, а раскладка говорит, сколько уйдёт
 * пользователю и сколько удержит провайдер комиссией.
 */
final class RefundPlanData extends Data
{
    /**
     * @param  int  $availableBalance  доступный остаток пользователя в копейках
     * @param  int  $maximumAmount  потолок возврата: меньшее из остатка и доступного по платежам
     * @param  array<int, RefundAllocationData>  $allocations  доли запрошенной суммы по платежам
     * @param  int  $amount  списание с баланса, покрытое раскладкой
     * @param  int  $payoutAmount  сумма, уходящая пользователю по всей раскладке
     * @param  int  $feeAmount  комиссия провайдера, удержанная по всей раскладке
     */
    public function __construct(
        public int $availableBalance,
        public int $maximumAmount,
        #[DataCollectionOf(RefundAllocationData::class)]
        public array $allocations = [],
        public int $amount = 0,
        public int $payoutAmount = 0,
        public int $feeAmount = 0,
    ) {}

    /**
     * Раскладка суммы по платежам. Сумма складывается из долей, поэтому
     * итоги считаются по ним, а не наоборот.
     *
     * @param  array<int, RefundAllocationData>  $allocations
     */
    public static function allocated(int $availableBalance, int $maximumAmount, array $allocations): self
    {
        return new self(
            availableBalance: $availableBalance,
            maximumAmount: $maximumAmount,
            allocations: $allocations,
            amount: array_sum(array_map(
                static fn (RefundAllocationData $allocation): int => $allocation->amount,
                $allocations,
            )),
            payoutAmount: array_sum(array_map(
                static fn (RefundAllocationData $allocation): int => $allocation->payoutAmount,
                $allocations,
            )),
            feeAmount: array_sum(array_map(
                static fn (RefundAllocationData $allocation): int => $allocation->feeAmount,
                $allocations,
            )),
        );
    }

    /**
     * Помещается ли запрошенная сумма в потолок и целиком ли она разложилась
     * по платежам. Доля, выплата которой меньше минимальной суммы возврата,
     * не берётся, поэтому раскладка может покрыть не всё.
     */
    public function covers(int $amount): bool
    {
        return $amount > 0 && $amount <= $this->maximumAmount && $this->amount === $amount;
    }

    /**
     * Наибольшая сумма не больше запрошенной, которую раскладка покрывает
     * целиком. Сумме сверх потолка раскладка не считается вовсе — достижим сам
     * потолок, и он покрывается по построению; сумма в пределах потолка
     * достижима ровно настолько, насколько её покрыли доли. Именно её и стоит
     * называть в отказе: потолок здесь администратору не поможет — он уже
     * просил меньше.
     */
    public function reachableAmount(int $amount): int
    {
        return $amount > $this->maximumAmount ? $this->maximumAmount : $this->amount;
    }
}

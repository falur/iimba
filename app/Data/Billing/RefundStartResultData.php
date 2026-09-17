<?php

declare(strict_types=1);

namespace App\Data\Billing;

use Spatie\LaravelData\Data;

/**
 * Итог запуска возврата. Отказ называет ближайшую достижимую сумму: именно её
 * администратор и увидит вместо запрошенной. Запущенный возврат может
 * распасться на несколько записей — по одной на каждый платёж раскладки, —
 * и часть из них провайдер вправе не принять.
 */
final class RefundStartResultData extends Data
{
    /**
     * @param  array<int, int>  $refundIds  заведённые возвраты
     * @param  int  $reachableAmount  ближайшая достижимая сумма возврата в копейках
     */
    public function __construct(
        public bool $isStarted,
        public array $refundIds = [],
        public int $reachableAmount = 0,
        public int $payoutAmount = 0,
        public int $feeAmount = 0,
    ) {}

    /**
     * @param  array<int, int>  $refundIds
     */
    public static function started(array $refundIds, int $payoutAmount, int $feeAmount): self
    {
        return new self(
            isStarted: true,
            refundIds: $refundIds,
            payoutAmount: $payoutAmount,
            feeAmount: $feeAmount,
        );
    }

    /**
     * Сумма не запускается: она либо не помещается в потолок, либо не
     * раскладывается по платежам целиком. Администратору называется не потолок,
     * а ближайшая достижимая сумма: запрошенная могла быть меньше потолка,
     * и тогда потолок отказа не объясняет.
     */
    public static function notReachable(int $reachableAmount): self
    {
        return new self(isStarted: false, reachableAmount: $reachableAmount);
    }
}

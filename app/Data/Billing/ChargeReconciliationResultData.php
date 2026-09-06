<?php

declare(strict_types=1);

namespace App\Data\Billing;

use Spatie\LaravelData\Data;

/**
 * Итог прогона сверки. Недоступность провайдера возвращается признаком:
 * прогон прекращается целиком, потому что помеченная сверенной генерация
 * второго шанса уже не получит.
 */
final class ChargeReconciliationResultData extends Data
{
    /**
     * @param  int  $reconciledCount  генераций, по которым провайдер выставил счёт
     * @param  int  $differenceCount  из них с расхождением нашего списания и факта
     * @param  int  $refinedCount  из них уточнённых денежной операцией
     * @param  int  $differenceAmount  суммарная величина расхождения в копейках
     */
    public function __construct(
        public bool $isProviderAvailable,
        public int $reconciledCount,
        public int $differenceCount,
        public int $refinedCount,
        public int $differenceAmount,
    ) {}

    public static function completed(
        int $reconciledCount,
        int $differenceCount,
        int $refinedCount,
        int $differenceAmount,
    ): self {
        return new self(
            isProviderAvailable: true,
            reconciledCount: $reconciledCount,
            differenceCount: $differenceCount,
            refinedCount: $refinedCount,
            differenceAmount: $differenceAmount,
        );
    }

    /**
     * Провайдер не ответил: сверенным не помечено ничего, повтор по расписанию.
     */
    public static function providerUnavailable(): self
    {
        return new self(
            isProviderAvailable: false,
            reconciledCount: 0,
            differenceCount: 0,
            refinedCount: 0,
            differenceAmount: 0,
        );
    }
}

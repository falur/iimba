<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use RuntimeException;

/**
 * Средства под возврат заморозить не удалось: доступный остаток уменьшился
 * между расчётом потолка и созданием удержания. Живёт внутри запуска возврата
 * и наружу не выходит — им откатывается транзакция цепочки, а администратору
 * возвращается отказ с пересчитанным потолком.
 */
final class RefundHoldFailedException extends RuntimeException
{
    public function __construct(public readonly int $shortfallAmount)
    {
        parent::__construct(message: 'Средства под возврат заморозить не удалось.');
    }
}

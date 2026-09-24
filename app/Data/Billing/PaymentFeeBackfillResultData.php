<?php

declare(strict_types=1);

namespace App\Data\Billing;

use Spatie\LaravelData\Data;

/**
 * Итог дозапроса комиссий: сколько платежей получили фактическую комиссию
 * и сколько их осталось ждать следующего запуска — предел партии бережёт
 * от обхода всех платежей одним запуском с запросом к провайдеру на каждый.
 */
final class PaymentFeeBackfillResultData extends Data
{
    public function __construct(
        public int $saved = 0,
        public int $remaining = 0,
    ) {}
}

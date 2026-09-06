<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Событие счёта провайдера за один запрос. Идентификатор запроса оставлен
 * для сопоставления с генерацией, а стоимость приведена к внутренней единице —
 * тысячным долям копейки: единицы провайдера за контракт не выходят.
 */
final class MediaBillingEventData extends Data
{
    public function __construct(
        public string $requestId,
        public int $costThousandths,
    ) {}
}

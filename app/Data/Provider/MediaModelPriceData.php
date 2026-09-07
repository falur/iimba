<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Цена провайдера за единицу тарификации одного эндпоинта. Название единицы
 * приходит строкой провайдера: их набор он меняет сам, и неизвестное значение
 * синхронизацию ронять не должно. Цена уже приведена к внутренней единице —
 * тысячным долям копейки.
 */
final class MediaModelPriceData extends Data
{
    public function __construct(
        public string $billingUnit,
        public int $unitPrice,
    ) {}
}

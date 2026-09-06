<?php

declare(strict_types=1);

namespace App\Data\Billing;

use Spatie\LaravelData\Data;

/**
 * Итог попытки удержать средства. При отказе известно, сколько не хватило:
 * ровно эту сумму пользователю и предлагается пополнить.
 */
final class HoldResultData extends Data
{
    public function __construct(
        public bool $isHeld,
        public ?int $operationId = null,
        public int $shortfallAmount = 0,
    ) {}

    public static function held(int $operationId): self
    {
        return new self(isHeld: true, operationId: $operationId);
    }

    public static function insufficientFunds(int $shortfallAmount): self
    {
        return new self(isHeld: false, operationId: null, shortfallAmount: $shortfallAmount);
    }
}

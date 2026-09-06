<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\BalanceOperationDirection;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Корректировка баланса администратором: сумма в копейках, направление
 * и обязательная причина. Без причины корректировка не сохраняется.
 */
final class BalanceAdjustmentData extends Data
{
    public function __construct(
        #[Required, IntegerType, Min(1)]
        public int $amount,
        #[Required]
        public BalanceOperationDirection $direction,
        #[Required, StringType, Min(3), Max(255)]
        public string $reason,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'amount' => 'сумма',
            'direction' => 'направление',
            'reason' => 'причина',
        ];
    }
}

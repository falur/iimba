<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Models\BalanceOperation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BalanceOperation>
 */
class BalanceOperationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * По умолчанию — закрытое пополнение: операция, совершённая целиком и сразу.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => BalanceOperationType::TopUp,
            'direction' => BalanceOperationDirection::Plus,
            'amount' => 100_00,
            'status' => BalanceOperationStatus::Closed,
            'idempotency_key' => 'test:'.Str::uuid()->toString(),
            'provider_cost' => null,
            'author_id' => null,
            'reason' => null,
            'expires_at' => null,
            'closed_at' => now(),
        ];
    }

    /**
     * Действующее удержание.
     */
    public function activeHold(int $amount = 10_00): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => BalanceOperationType::Hold,
            'direction' => BalanceOperationDirection::Minus,
            'amount' => $amount,
            'status' => BalanceOperationStatus::Active,
            'expires_at' => now()->addMinutes(15),
            'closed_at' => null,
        ]);
    }

    /**
     * Удержание с истёкшим сроком.
     */
    public function expiredHold(int $amount = 10_00): static
    {
        return $this->activeHold($amount)->state(fn (array $attributes): array => [
            'expires_at' => now()->subMinute(),
        ]);
    }

    /**
     * Списание фактической стоимости.
     */
    public function charge(int $amount, ?int $providerCost = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => BalanceOperationType::Charge,
            'direction' => BalanceOperationDirection::Minus,
            'amount' => $amount,
            'provider_cost' => $providerCost,
        ]);
    }
}

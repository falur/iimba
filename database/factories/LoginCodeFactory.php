<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\LoginCode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<LoginCode>
 */
class LoginCodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
        ];
    }

    /**
     * Код с известным значением: тест сверяет именно его.
     */
    public function withCode(string $code): static
    {
        return $this->state(fn (array $attributes): array => [
            'code_hash' => Hash::make($code),
        ]);
    }

    /**
     * Просроченный код.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'expires_at' => now()->subMinute(),
        ]);
    }
}

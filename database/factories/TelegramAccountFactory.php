<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\TelegramAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TelegramAccount>
 */
class TelegramAccountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * По умолчанию — действующее подключение: бот не заблокирован, сообщения
     * по нему доходят.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'telegram_user_id' => fake()->unique()->numberBetween(int1: 100_000, int2: 999_999_999),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'username' => fake()->unique()->userName(),
            'muted_at' => null,
            'linked_at' => now(),
        ];
    }

    /**
     * Подключение, по которому бот заблокирован получателем: сообщения ему
     * не отправляются.
     */
    public function muted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'muted_at' => now(),
        ]);
    }
}

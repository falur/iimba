<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\TelegramLinkToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TelegramLinkToken>
 */
class TelegramLinkTokenFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * По умолчанию — действующий код: ссылка по нему подключает аккаунт.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'token' => Str::random(32),
            'expires_at' => now()->addMonth(),
        ];
    }

    /**
     * Код, срок которого вышел: аккаунта он не открывает, а уборка вправе
     * его удалить.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'expires_at' => now()->subDay(),
        ]);
    }
}

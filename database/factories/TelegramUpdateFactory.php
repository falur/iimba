<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BotUpdateKind;
use App\Models\TelegramUpdate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TelegramUpdate>
 */
class TelegramUpdateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * По умолчанию — полученное, но ещё не разобранное обновление о запуске
     * бота: именно такую строку оставляет остановка службы посреди пачки.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $telegramUserId = fake()->numberBetween(int1: 100_000, int2: 999_999_999);

        return [
            'update_id' => fake()->unique()->numberBetween(int1: 1, int2: 999_999_999),
            'kind' => BotUpdateKind::Start,
            'telegram_user_id' => $telegramUserId,
            'start_token' => null,
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'username' => fake()->unique()->userName(),
            'payload' => '{}',
            'received_at' => now(),
            'processed_at' => null,
        ];
    }

    /**
     * Разобранное обновление: работа по нему завершена, и уборка вправе
     * его удалить.
     */
    public function processed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'processed_at' => now(),
        ]);
    }

    /**
     * Обновление вида, который приложению не нужен: оно двигает подтверждение
     * для Telegram, но действия не требует.
     */
    public function unknownKind(): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => null,
            'telegram_user_id' => null,
            'first_name' => null,
            'last_name' => null,
            'username' => null,
        ]);
    }
}

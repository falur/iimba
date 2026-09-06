<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Chat;
use App\Models\ChatModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Chat>
 */
class ChatFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'chat_model_id' => ChatModel::factory(),
            'title' => fake()->sentence(3),
            'is_title_manual' => false,
            'context_depth' => Chat::DEFAULT_CONTEXT_DEPTH,
            'last_message_at' => null,
        ];
    }

    /**
     * Чат с переименованием: название больше не меняется автоматически.
     */
    public function manuallyTitled(string $title): static
    {
        return $this->state(fn (array $attributes): array => [
            'title' => $title,
            'is_title_manual' => true,
        ]);
    }

    /**
     * Чат с заданным временем последнего сообщения: им определяется порядок списка.
     */
    public function lastMessageAt(string $dateTime): static
    {
        return $this->state(fn (array $attributes): array => [
            'last_message_at' => $dateTime,
        ]);
    }
}

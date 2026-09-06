<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ChatMessageRole;
use App\Enums\ChatMessageStatus;
use App\Models\Chat;
use App\Models\ChatMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatMessage>
 */
class ChatMessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * По умолчанию — сообщение пользователя: у него нет ни токенов, ни списания.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'chat_id' => Chat::factory(),
            'role' => ChatMessageRole::User,
            'content' => fake()->sentence(),
            'chat_model_id' => null,
            'status' => ChatMessageStatus::Completed,
            'prompt_tokens' => null,
            'completion_tokens' => null,
            'provider_cost' => null,
            'charged_amount' => null,
            'provider_generation_id' => null,
        ];
    }

    /**
     * Завершённый ответ модели с расходом токенов и списанием.
     */
    public function assistant(int $chatModelId, int $chargedAmount = 5_00): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => ChatMessageRole::Assistant,
            'chat_model_id' => $chatModelId,
            'status' => ChatMessageStatus::Completed,
            'prompt_tokens' => 100,
            'completion_tokens' => 200,
            'provider_cost' => intdiv(num1: $chargedAmount, num2: 2),
            'charged_amount' => $chargedAmount,
            'provider_generation_id' => 'gen-'.fake()->uuid(),
        ]);
    }

    /**
     * Ответ с заданным состоянием: остановленный или неудавшийся.
     */
    public function status(ChatMessageStatus $status, string $content = ''): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => ChatMessageRole::Assistant,
            'status' => $status,
            'content' => $content,
        ]);
    }
}

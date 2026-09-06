<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ChatModelProvider;
use App\Enums\ChatModelProviderStatus;
use App\Models\ChatModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatModel>
 */
class ChatModelFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Модель по умолчанию доступна для новых запросов: она есть в перечне,
     * включена администратором и доступна у провайдера.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => ChatModelProvider::OpenRouter,
            'model_code' => fake()->unique()->slug(2).'/'.fake()->slug(2),
            'provider_name' => fake()->words(nb: 2, asText: true),
            'provider_description' => fake()->sentence(),
            'provider_status' => ChatModelProviderStatus::Available,
            'is_listed' => true,
            'is_active' => true,
            'markup_percent' => null,
            'name' => null,
            'description' => null,
            'sort_order' => 0,
            'context_length' => 163840,
            'input_price_per_million_tokens' => 200_000,
            'output_price_per_million_tokens' => 800_000,
            'synced_at' => now(),
        ];
    }

    /**
     * Модель, выключенная администратором.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    /**
     * Модель, убранная из перечня приложения.
     */
    public function unlisted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_listed' => false,
        ]);
    }

    /**
     * Модель, недоступная у провайдера.
     */
    public function providerStatus(ChatModelProviderStatus $status): static
    {
        return $this->state(fn (array $attributes): array => [
            'provider_status' => $status,
        ]);
    }
}

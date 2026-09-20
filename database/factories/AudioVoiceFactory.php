<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AudioVoicePreviewState;
use App\Enums\AudioVoiceSource;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AudioVoice>
 */
class AudioVoiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Голос по умолчанию доступен для выбора: он есть в перечне схемы модели,
     * включён администратором и провайдером принят. Язык закодирован
     * в идентификаторе, как это делает часть провайдеров.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'audio_model_id' => AudioModel::factory(),
            'voice_id' => 'ru-RU-'.fake()->unique()->firstName(),
            'provider_name' => fake()->firstName(),
            'name' => null,
            'language' => 'ru',
            'source' => AudioVoiceSource::ProviderSchema,
            'is_listed' => true,
            'is_active' => true,
            'sort_order' => 0,
            'preview_state' => AudioVoicePreviewState::Ready,
            'synced_at' => now(),
        ];
    }

    /**
     * Голос, заданный настройкой приложения: схема модели перечня не даёт.
     */
    public function fromApplicationSettings(): static
    {
        return $this->state(fn (array $attributes): array => [
            'source' => AudioVoiceSource::ApplicationSettings,
        ]);
    }

    /**
     * Многоязычный голос: язык в его идентификаторе не закодирован.
     */
    public function multilingual(): static
    {
        return $this->state(fn (array $attributes): array => [
            'voice_id' => fake()->unique()->firstName(),
            'language' => null,
        ]);
    }

    /**
     * Голос заданного языка.
     */
    public function speaking(string $language): static
    {
        return $this->state(fn (array $attributes): array => [
            'voice_id' => $language.'-'.fake()->unique()->firstName(),
            'language' => $language,
        ]);
    }

    /**
     * Голос, выключенный администратором.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    /**
     * Голос, исчезнувший из перечня: запись хранится ради истории генераций.
     */
    public function unlisted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_listed' => false,
        ]);
    }

    /**
     * Голос, образец которого ещё не снимался.
     */
    public function withoutPreview(): static
    {
        return $this->state(fn (array $attributes): array => [
            'preview_state' => AudioVoicePreviewState::Pending,
        ]);
    }

    /**
     * Голос, идентификатор которого провайдер не принял: в выбор он
     * не попадает.
     */
    public function unsupported(): static
    {
        return $this->state(fn (array $attributes): array => [
            'preview_state' => AudioVoicePreviewState::Unsupported,
        ]);
    }
}

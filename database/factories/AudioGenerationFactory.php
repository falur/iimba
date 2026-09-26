<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AudioKind;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Models\User;
use App\Support\ApplicationSettings;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AudioGeneration>
 */
class AudioGenerationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Генерация по умолчанию — озвучка в очереди: удержание создано,
     * задача выполнения её ещё не взяла.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $prompt = fake()->sentence();

        return [
            'user_id' => User::factory(),
            'audio_model_id' => AudioModel::factory(),
            // Голос принадлежит модели генерации, поэтому заводится от уже
            // разрешённого её идентификатора, а не своей отдельной моделью.
            'audio_voice_id' => fn (array $attributes): AudioVoice => AudioVoice::factory()->create([
                'audio_model_id' => $attributes['audio_model_id'],
            ]),
            'kind' => AudioKind::Speech,
            'status' => MediaGenerationStatus::Queued,
            'prompt' => $prompt,
            'lyrics' => null,
            'duration_seconds' => null,
            'prompt_characters' => mb_strlen($prompt),
            'held_amount' => 10_000,
            'markup_percent' => ApplicationSettings::DEFAULT_MARKUP_PERCENT,
            'provider_cost' => null,
            'provider_actual_cost' => null,
            'charged_amount' => null,
            'provider_request_id' => null,
            'failure_reason' => null,
            'started_at' => null,
            'finished_at' => null,
            'reconciled_at' => null,
        ];
    }

    /**
     * Генерация музыки: голоса у неё нет, а длительность заказана.
     */
    public function music(): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => AudioKind::Music,
            'audio_model_id' => AudioModel::factory()->music(),
            'audio_voice_id' => null,
            'lyrics' => fake()->sentences(nb: 2, asText: true),
            'duration_seconds' => 60,
        ]);
    }

    /**
     * Генерация звукового эффекта.
     */
    public function soundEffect(): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => AudioKind::SoundEffect,
            'audio_model_id' => AudioModel::factory()->soundEffect(),
            'audio_voice_id' => null,
            'duration_seconds' => 5,
        ]);
    }

    /**
     * Расшифровка: голоса и текста у неё нет, а длительность взята
     * из загруженной записи.
     */
    public function transcription(): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => AudioKind::Transcription,
            'audio_model_id' => AudioModel::factory()->transcription(),
            'audio_voice_id' => null,
            'prompt' => '',
            'prompt_characters' => 0,
            'duration_seconds' => 90,
        ]);
    }

    /**
     * Генерация, которую провайдер принял в работу.
     */
    public function running(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => MediaGenerationStatus::Running,
            'provider_request_id' => fake()->uuid(),
            'started_at' => now(),
        ]);
    }

    /**
     * Готовая генерация с фактическим списанием.
     */
    public function succeeded(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => MediaGenerationStatus::Succeeded,
            'provider_request_id' => fake()->uuid(),
            'provider_cost' => 5_000,
            'charged_amount' => 10_000,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ]);
    }

    /**
     * Сверенная генерация: провайдер выставил счёт, и он сохранён в записи.
     */
    public function reconciled(int $providerActualCost): static
    {
        return $this->state(fn (array $attributes): array => [
            'provider_actual_cost' => $providerActualCost,
            'reconciled_at' => now(),
        ]);
    }

    /**
     * Генерация, завершившаяся отказом: удержание возвращено, списания нет.
     */
    public function failed(MediaGenerationFailureReason $reason = MediaGenerationFailureReason::ProviderError): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => MediaGenerationStatus::Failed,
            'failure_reason' => $reason,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ]);
    }

    /**
     * Генерация, отменённая пользователем до начала выполнения.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => MediaGenerationStatus::Cancelled,
            'finished_at' => now(),
        ]);
    }
}

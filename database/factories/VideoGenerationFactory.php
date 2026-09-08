<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Data\Video\VideoGenerationParameterData;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use App\Enums\VideoGenerationMode;
use App\Enums\VideoParameter;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Models\VideoModel;
use App\Support\ApplicationSettings;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VideoGeneration>
 */
class VideoGenerationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Генерация по умолчанию стоит в очереди: удержание создано,
     * задача выполнения её ещё не взяла.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'video_model_id' => VideoModel::factory(),
            'mode' => VideoGenerationMode::TextToVideo,
            'status' => MediaGenerationStatus::Queued,
            'prompt' => fake()->sentence(),
            'parameters' => [
                new VideoGenerationParameterData(
                    name: VideoParameter::Duration,
                    value: '5',
                ),
            ],
            'duration_seconds' => 5,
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

    /**
     * Генерация режима оживления изображения.
     */
    public function imageToVideo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'mode' => VideoGenerationMode::ImageToVideo,
            'video_model_id' => VideoModel::factory()->imageToVideo(),
        ]);
    }

    /**
     * Генерация режима изменения видео.
     */
    public function videoToVideo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'mode' => VideoGenerationMode::VideoToVideo,
            'video_model_id' => VideoModel::factory()->videoToVideo(),
        ]);
    }
}

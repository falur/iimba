<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Data\Image\ImageGenerationParameterData;
use App\Enums\ImageGenerationFailureReason;
use App\Enums\ImageGenerationMode;
use App\Enums\ImageGenerationStatus;
use App\Enums\ImageParameter;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\User;
use App\Support\ApplicationSettings;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImageGeneration>
 */
class ImageGenerationFactory extends Factory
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
            'image_model_id' => ImageModel::factory(),
            'mode' => ImageGenerationMode::TextToImage,
            'status' => ImageGenerationStatus::Queued,
            'prompt' => fake()->sentence(),
            'parameters' => [
                new ImageGenerationParameterData(
                    name: ImageParameter::ImageSize,
                    value: 'square_hd',
                ),
            ],
            'images_count' => 1,
            'held_amount' => 800,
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
            'status' => ImageGenerationStatus::Running,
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
            'status' => ImageGenerationStatus::Succeeded,
            'provider_request_id' => fake()->uuid(),
            'provider_cost' => 400,
            'charged_amount' => 800,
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
    public function failed(ImageGenerationFailureReason $reason = ImageGenerationFailureReason::ProviderError): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ImageGenerationStatus::Failed,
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
            'status' => ImageGenerationStatus::Cancelled,
            'finished_at' => now(),
        ]);
    }

    /**
     * Генерация режима изменения: к промпту добавлено исходное изображение.
     */
    public function imageEdit(): static
    {
        return $this->state(fn (array $attributes): array => [
            'mode' => ImageGenerationMode::ImageEdit,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Data\Video\VideoModelParameterData;
use App\Data\Video\VideoPriceMultiplierData;
use App\Data\Video\VideoPriceRuleData;
use App\Enums\MediaSourceFileField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Enums\VideoGenerationMode;
use App\Enums\VideoParameter;
use App\Enums\VideoPriceFormula;
use App\Models\VideoModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VideoModel>
 */
class VideoModelFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Модель по умолчанию доступна для новых запросов: она есть в перечне,
     * включена администратором и доступна у провайдера. Ожидаемая цена
     * провайдера задана в тысячных долях копейки за секунду ролика.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => ModelProvider::Fal,
            'model_code' => 'fal-ai/'.fake()->unique()->slug(2),
            'mode' => VideoGenerationMode::TextToVideo,
            'provider_name' => fake()->words(nb: 2, asText: true),
            'provider_description' => fake()->sentence(),
            'provider_status' => ModelProviderStatus::Available,
            'is_listed' => true,
            'is_active' => true,
            'markup_percent' => null,
            'name' => null,
            'description' => null,
            'sort_order' => 0,
            'price_rule' => new VideoPriceRuleData(
                formula: VideoPriceFormula::PerSecond,
                expectedUnit: 'seconds',
                expectedUnitPrice: 1_000_000,
            ),
            'provider_billing_unit' => 'seconds',
            'provider_unit_price' => 1_000_000,
            'source_file_field' => null,
            'parameters' => [
                new VideoModelParameterData(
                    name: VideoParameter::Duration,
                    values: ['5', '8'],
                ),
                new VideoModelParameterData(
                    name: VideoParameter::AspectRatio,
                    values: ['16:9', '9:16'],
                ),
            ],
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
     * Модель в заданном состоянии у провайдера.
     */
    public function providerStatus(ModelProviderStatus $status): static
    {
        return $this->state(fn (array $attributes): array => [
            'provider_status' => $status,
        ]);
    }

    /**
     * Модель, которую приложение перестало поддерживать: запись хранится
     * только ради истории генераций.
     */
    public function unsupported(): static
    {
        return $this->providerStatus(ModelProviderStatus::Unsupported);
    }

    /**
     * Модель оживления изображения: к промпту добавляется исходное изображение.
     */
    public function imageToVideo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'mode' => VideoGenerationMode::ImageToVideo,
            'source_file_field' => MediaSourceFileField::ImageUrl,
        ]);
    }

    /**
     * Модель изменения видео: к промпту добавляется исходный ролик.
     */
    public function videoToVideo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'mode' => VideoGenerationMode::VideoToVideo,
            'source_file_field' => MediaSourceFileField::VideoUrl,
        ]);
    }

    /**
     * Модель с тарификацией за ролик целиком: длительность на цену не влияет.
     */
    public function perVideo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'price_rule' => new VideoPriceRuleData(
                formula: VideoPriceFormula::PerVideo,
                expectedUnit: 'videos',
                expectedUnitPrice: 5_000_000,
            ),
            'provider_billing_unit' => 'videos',
            'provider_unit_price' => 5_000_000,
        ]);
    }

    /**
     * Модель с множителем количества единиц по значению параметра.
     */
    public function withResolutionMultiplier(): static
    {
        return $this->state(fn (array $attributes): array => [
            'price_rule' => new VideoPriceRuleData(
                formula: VideoPriceFormula::PerSecond,
                expectedUnit: 'seconds',
                expectedUnitPrice: 1_000_000,
                multipliers: [
                    new VideoPriceMultiplierData(
                        parameter: VideoParameter::Resolution,
                        values: ['720p' => 1000, '1080p' => 2000],
                    ),
                ],
            ),
            'parameters' => [
                new VideoModelParameterData(
                    name: VideoParameter::Duration,
                    values: ['5', '8'],
                ),
                new VideoModelParameterData(
                    name: VideoParameter::Resolution,
                    values: ['720p', '1080p'],
                ),
            ],
        ]);
    }

    /**
     * Модель без формулы количества единиц: её цену объявить нельзя.
     */
    public function withoutPriceRule(): static
    {
        return $this->state(fn (array $attributes): array => [
            'price_rule' => null,
        ]);
    }

    /**
     * Модель, цену которой провайдер не отдал: посчитать генерацию нечем.
     */
    public function withoutProviderPrice(): static
    {
        return $this->state(fn (array $attributes): array => [
            'provider_billing_unit' => null,
            'provider_unit_price' => null,
        ]);
    }

    /**
     * Модель без выводимой длительности: формуле за секунду её взять неоткуда.
     */
    public function withoutDuration(): static
    {
        return $this->state(fn (array $attributes): array => [
            'parameters' => [
                new VideoModelParameterData(
                    name: VideoParameter::AspectRatio,
                    values: ['16:9', '9:16'],
                ),
            ],
        ]);
    }
}

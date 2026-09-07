<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Data\Image\ImageModelParameterData;
use App\Data\Image\ImagePriceMultiplierData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImagePriceStepData;
use App\Enums\ImageGenerationMode;
use App\Enums\ImageParameter;
use App\Enums\ImagePriceFormula;
use App\Enums\MediaSourceImageField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Models\ImageModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImageModel>
 */
class ImageModelFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Модель по умолчанию доступна для новых запросов: она есть в перечне,
     * включена администратором и доступна у провайдера. Ожидаемая цена
     * провайдера задана в тысячных долях копейки за единицу тарификации.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => ModelProvider::Fal,
            'model_code' => 'fal-ai/'.fake()->unique()->slug(2),
            'mode' => ImageGenerationMode::TextToImage,
            'provider_name' => fake()->words(nb: 2, asText: true),
            'provider_description' => fake()->sentence(),
            'provider_status' => ModelProviderStatus::Available,
            'is_listed' => true,
            'is_active' => true,
            'markup_percent' => null,
            'name' => null,
            'description' => null,
            'sort_order' => 0,
            'price_rule' => new ImagePriceRuleData(
                formula: ImagePriceFormula::PerImage,
                expectedUnit: 'images',
                expectedUnitPrice: 400_000,
            ),
            'provider_billing_unit' => 'images',
            'provider_unit_price' => 400_000,
            'size_limits' => null,
            'source_image_field' => null,
            'max_images' => 4,
            'parameters' => [
                new ImageModelParameterData(
                    name: ImageParameter::ImageSize,
                    values: ['square_hd', 'portrait_4_3', 'landscape_16_9'],
                ),
                new ImageModelParameterData(
                    name: ImageParameter::OutputFormat,
                    values: ['jpeg', 'png'],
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
     * Модель режима изменения: к промпту добавляется исходное изображение.
     */
    public function imageEdit(): static
    {
        return $this->state(fn (array $attributes): array => [
            'mode' => ImageGenerationMode::ImageEdit,
            'source_image_field' => MediaSourceImageField::Multiple,
        ]);
    }

    /**
     * Модель с тарификацией за мегапиксель: размер выводится из параметров.
     */
    public function megapixel(): static
    {
        return $this->state(fn (array $attributes): array => [
            'price_rule' => new ImagePriceRuleData(
                formula: ImagePriceFormula::PerArea,
                expectedUnit: 'megapixels',
                expectedUnitPrice: 300_000,
            ),
            'provider_billing_unit' => 'megapixels',
            'provider_unit_price' => 300_000,
            'parameters' => [
                new ImageModelParameterData(
                    name: ImageParameter::AspectRatio,
                    values: ['1:1', '16:9', '4:3'],
                ),
                new ImageModelParameterData(
                    name: ImageParameter::Resolution,
                    values: ['1K', '2K'],
                ),
            ],
        ]);
    }

    /**
     * Модель со ступенями числа единиц по площади результата.
     */
    public function tiered(): static
    {
        return $this->state(fn (array $attributes): array => [
            'price_rule' => new ImagePriceRuleData(
                formula: ImagePriceFormula::PerAreaSteps,
                expectedUnit: 'units',
                expectedUnitPrice: 675_000,
                steps: [
                    new ImagePriceStepData(maxPixels: 2359296, units: 1000),
                    new ImagePriceStepData(maxPixels: 4194304, units: 2000),
                ],
            ),
            'provider_billing_unit' => 'units',
            'provider_unit_price' => 675_000,
        ]);
    }

    /**
     * Модель с множителем цены по значению параметра.
     */
    public function withResolutionMultiplier(): static
    {
        return $this->state(fn (array $attributes): array => [
            'price_rule' => new ImagePriceRuleData(
                formula: ImagePriceFormula::PerImage,
                expectedUnit: 'images',
                expectedUnitPrice: 400_000,
                multipliers: [
                    new ImagePriceMultiplierData(
                        parameter: ImageParameter::Resolution,
                        values: ['1K' => 1000, '2K' => 1500, '4K' => 2000],
                    ),
                ],
            ),
            'parameters' => [
                new ImageModelParameterData(
                    name: ImageParameter::Resolution,
                    values: ['1K', '2K', '4K'],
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
     * Модель, отдающая одно изображение за генерацию.
     */
    public function singleImage(): static
    {
        return $this->state(fn (array $attributes): array => [
            'max_images' => 1,
        ]);
    }
}

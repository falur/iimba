<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Data\Audio\AudioPriceRuleData;
use App\Enums\AudioDurationSource;
use App\Enums\AudioDurationUnit;
use App\Enums\AudioKind;
use App\Enums\AudioPriceFormula;
use App\Enums\MediaSourceFileField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Models\AudioModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AudioModel>
 */
class AudioModelFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Модель по умолчанию — озвучка, доступная для новых запросов: она есть
     * в перечне, включена администратором и доступна у провайдера. Ожидаемая
     * цена провайдера задана в тысячных долях копейки за тысячу знаков.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => ModelProvider::Fal,
            'model_code' => 'fal-ai/'.fake()->unique()->slug(2),
            'kind' => AudioKind::Speech,
            'provider_name' => fake()->words(nb: 2, asText: true),
            'provider_description' => fake()->sentence(),
            'provider_status' => ModelProviderStatus::Available,
            'is_listed' => true,
            'is_active' => true,
            'markup_percent' => null,
            'name' => null,
            'description' => null,
            'sort_order' => 0,
            'price_rule' => new AudioPriceRuleData(
                formula: AudioPriceFormula::PerKilocharacter,
                expectedUnit: '1000 characters',
                expectedUnitPrice: 1_000_000,
            ),
            'duration_source' => AudioDurationSource::Parameter,
            'provider_billing_unit' => '1000 characters',
            'provider_unit_price' => 1_000_000,
            'prompt_field' => 'text',
            'source_file_field' => null,
            'lyrics_field' => null,
            'voice_field' => 'voice',
            'duration_field' => null,
            'duration_unit' => null,
            'duration_min' => null,
            'duration_max' => null,
            'max_prompt_characters' => 5000,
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
     * Модель музыки: тарифицируется за секунду звучания и принимает текст
     * песни отдельным полем.
     */
    public function music(): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => AudioKind::Music,
            'price_rule' => new AudioPriceRuleData(
                formula: AudioPriceFormula::PerSecond,
                expectedUnit: 'seconds',
                expectedUnitPrice: 20_000,
            ),
            'provider_billing_unit' => 'seconds',
            'provider_unit_price' => 20_000,
            'prompt_field' => 'prompt',
            'lyrics_field' => 'lyrics',
            'voice_field' => null,
            'duration_field' => 'duration',
            'duration_unit' => AudioDurationUnit::Seconds,
            'duration_min' => 1,
            'duration_max' => 300,
            'max_prompt_characters' => null,
        ]);
    }

    /**
     * Модель звуковых эффектов: тарифицируется за секунду, длительность
     * принимает своим полем.
     */
    public function soundEffect(): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => AudioKind::SoundEffect,
            'price_rule' => new AudioPriceRuleData(
                formula: AudioPriceFormula::PerSecond,
                expectedUnit: 'seconds',
                expectedUnitPrice: 20_000,
            ),
            'provider_billing_unit' => 'seconds',
            'provider_unit_price' => 20_000,
            'prompt_field' => 'prompt',
            'lyrics_field' => null,
            'voice_field' => null,
            'duration_field' => 'duration_seconds',
            'duration_unit' => AudioDurationUnit::Seconds,
            'duration_min' => 1,
            'duration_max' => 22,
            'max_prompt_characters' => null,
        ]);
    }

    /**
     * Модель с тарификацией за минуту звучания и полем длительности
     * в миллисекундах.
     */
    public function perMinute(): static
    {
        return $this->music()->state(fn (array $attributes): array => [
            'price_rule' => new AudioPriceRuleData(
                formula: AudioPriceFormula::PerMinute,
                expectedUnit: 'minutes',
                expectedUnitPrice: 6_000_000,
            ),
            'provider_billing_unit' => 'minutes',
            'provider_unit_price' => 6_000_000,
            'duration_field' => 'music_length_ms',
            'duration_unit' => AudioDurationUnit::Milliseconds,
            'duration_min' => 3,
            'duration_max' => 600,
        ]);
    }

    /**
     * Модель с ценой за генерацию: ни длительность, ни текст на число единиц
     * не влияют.
     */
    public function perGeneration(): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => AudioKind::Music,
            'price_rule' => new AudioPriceRuleData(
                formula: AudioPriceFormula::PerGeneration,
                expectedUnit: 'audios',
                expectedUnitPrice: 1_500_000,
            ),
            'provider_billing_unit' => 'audios',
            'provider_unit_price' => 1_500_000,
            'prompt_field' => 'prompt',
            'lyrics_field' => null,
            'voice_field' => null,
            'duration_field' => null,
            'duration_unit' => null,
            'duration_min' => null,
            'duration_max' => null,
            'max_prompt_characters' => null,
        ]);
    }

    /**
     * Модель расшифровки: текста не принимает вовсе, запись принимает полем
     * схемы входа, а число единиц считает по длительности этой записи.
     */
    public function transcription(): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => AudioKind::Transcription,
            'duration_source' => AudioDurationSource::SourceFile,
            'price_rule' => new AudioPriceRuleData(
                formula: AudioPriceFormula::PerMinute,
                expectedUnit: 'minutes',
                expectedUnitPrice: 80_000,
            ),
            'provider_billing_unit' => 'minutes',
            'provider_unit_price' => 80_000,
            'prompt_field' => null,
            'source_file_field' => MediaSourceFileField::AudioUrl,
            'lyrics_field' => null,
            'voice_field' => null,
            'duration_field' => null,
            'duration_unit' => null,
            'duration_min' => null,
            'duration_max' => null,
            'max_prompt_characters' => null,
        ]);
    }

    /**
     * Модель расшифровки, у которой в схеме входа нет поля записи: отправить
     * ей запись нечем.
     */
    public function transcriptionWithoutSourceField(): static
    {
        return $this->transcription()->state(fn (array $attributes): array => [
            'source_file_field' => null,
        ]);
    }

    /**
     * Модель с вложенным путём поля голоса: провайдер принимает его
     * внутри объекта.
     */
    public function withNestedVoiceField(): static
    {
        return $this->state(fn (array $attributes): array => [
            'voice_field' => 'voice_setting.voice_id',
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
     * Модель, которой формула считает по длительности, а поля длительности
     * у неё нет: посчитать такую генерацию нечем.
     */
    public function withoutDuration(): static
    {
        return $this->soundEffect()->state(fn (array $attributes): array => [
            'duration_field' => null,
            'duration_unit' => null,
            'duration_min' => null,
            'duration_max' => null,
        ]);
    }
}

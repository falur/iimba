<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'value' => (string) fake()->numberBetween(int1: 1, int2: 100),
        ];
    }

    /**
     * Наценка по умолчанию в процентах.
     */
    public function defaultMarkupPercent(int $percent): static
    {
        return $this->state(fn (array $attributes): array => [
            'key' => Setting::DEFAULT_MARKUP_PERCENT,
            'value' => (string) $percent,
        ]);
    }
}

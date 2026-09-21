<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ImageEditorProject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImageEditorProject>
 */
class ImageEditorProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->sentence(2),
            'document' => '{"objects":[]}',
        ];
    }

    /**
     * Проект с заданным документом сцены.
     */
    public function withDocument(string $document): static
    {
        return $this->state(fn (array $attributes): array => [
            'document' => $document,
        ]);
    }

    /**
     * Проект с заданной датой изменения: ею определяется порядок списка
     * и выбор проекта, который откроется при входе в редактор.
     */
    public function updatedAt(string $dateTime): static
    {
        return $this->state(fn (array $attributes): array => [
            'updated_at' => $dateTime,
        ]);
    }
}

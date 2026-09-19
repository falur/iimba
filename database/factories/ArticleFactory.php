<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Article;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * По умолчанию — опубликованная записка: именно её видит читатель,
     * и с ней работает большинство сценариев.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = 'Записка '.fake()->unique()->numberBetween(int1: 1, int2: 100_000);

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
            'preview_text' => 'Короткое описание записки номер '.$title.'.',
            'body' => '# '.$title."\n\nПолный текст записки разметкой Markdown.",
            'published_at' => now()->subDay(),
        ];
    }

    /**
     * Черновик: он виден только владельцу.
     */
    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => [
            'published_at' => null,
        ]);
    }

    /**
     * Опубликованная записка с заданной датой публикации.
     */
    public function publishedAt(string $publishedAt): static
    {
        return $this->state(fn (array $attributes): array => [
            'published_at' => $publishedAt,
        ]);
    }
}

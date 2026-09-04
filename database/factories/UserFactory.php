<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Аккаунт по умолчанию — обычный пользователь, прошедший вход по коду
     * и заполнивший профиль: без пароля, без ролей и без блокировки.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => null,
            'blocked_at' => null,
            'consent_at' => now(),
            'last_login_at' => now(),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Аккаунт с паролем — им пользуются только те, кто заходит в административную часть.
     * Приведение типа `hashed` хеширует значение при сохранении.
     */
    public function withPassword(string $password = 'password'): static
    {
        return $this->state(fn (array $attributes): array => [
            'password' => $password,
        ]);
    }

    /**
     * Заблокированный аккаунт.
     */
    public function blocked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'blocked_at' => now(),
        ]);
    }

    /**
     * Аккаунт сразу после первого входа: имя не указано, согласия не получены.
     */
    public function withoutProfile(): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => null,
            'consent_at' => null,
        ]);
    }
}

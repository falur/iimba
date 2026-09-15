<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->nameBesidesAdministrator(),
            'guard_name' => 'web',
        ];
    }

    /**
     * Название должности, кроме названия системной роли: её заводит развёртывание,
     * и совпадение нарушило бы уникальность пары «название, guard». Список должностей
     * русского словаря содержит «Администратор», поэтому совпадение случалось.
     */
    private function nameBesidesAdministrator(): string
    {
        do {
            $name = fake()->unique()->jobTitle();
        } while ($name === Role::ADMINISTRATOR_NAME);

        return $name;
    }
}

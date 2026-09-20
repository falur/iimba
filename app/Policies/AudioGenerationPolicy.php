<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\AudioGeneration;
use App\Models\User;

/**
 * Доступ к генерациям аудио в административной части. Администратор видит
 * текст, голос и результат, но запустить генерацию от имени пользователя
 * и изменить чужую не может.
 */
final class AudioGenerationPolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::AudioGenerationsViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, AudioGeneration $audioGeneration): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::AudioGenerationsView);
    }

    /**
     * Запуск генерации от имени пользователя недоступен никому.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Чужая генерация не изменяется.
     */
    public function update(User $user, AudioGeneration $audioGeneration): bool
    {
        return false;
    }

    /**
     * Удалённая пользователем генерация остаётся в системе: без неё
     * нельзя разобрать спорное списание.
     */
    public function delete(User $user, AudioGeneration $audioGeneration): bool
    {
        return false;
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\VideoGeneration;

/**
 * Доступ к генерациям видео в административной части. Администратор видит
 * параметры, промпт и результат, но запустить генерацию от имени пользователя
 * и изменить чужую не может.
 */
final class VideoGenerationPolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::VideoGenerationsViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, VideoGeneration $videoGeneration): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::VideoGenerationsView);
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
    public function update(User $user, VideoGeneration $videoGeneration): bool
    {
        return false;
    }

    /**
     * Удалённая пользователем генерация остаётся в системе: без неё
     * нельзя разобрать спорное списание.
     */
    public function delete(User $user, VideoGeneration $videoGeneration): bool
    {
        return false;
    }
}

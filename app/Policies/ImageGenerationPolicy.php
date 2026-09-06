<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ImageGeneration;
use App\Models\User;

/**
 * Доступ к генерациям изображений в административной части. Администратор
 * видит параметры, промпт и результат, но запустить генерацию от имени
 * пользователя и изменить чужую не может.
 */
final class ImageGenerationPolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ImageGenerationsViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ImageGeneration $imageGeneration): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ImageGenerationsView);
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
    public function update(User $user, ImageGeneration $imageGeneration): bool
    {
        return false;
    }

    /**
     * Удалённая пользователем генерация остаётся в системе: без неё
     * нельзя разобрать спорное списание.
     */
    public function delete(User $user, ImageGeneration $imageGeneration): bool
    {
        return false;
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Chat;
use App\Models\User;

/**
 * Доступ к чатам в административной части. Администратор видит переписку,
 * но не может её изменить и не может писать от имени пользователя.
 */
final class ChatPolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ChatsViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Chat $chat): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ChatsView);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Chat $chat): bool
    {
        return false;
    }

    /**
     * Удалённый пользователем чат остаётся в системе: без переписки
     * нельзя разобрать спорное списание.
     */
    public function delete(User $user, Chat $chat): bool
    {
        return false;
    }
}

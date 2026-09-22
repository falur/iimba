<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

final class UserPolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::UsersViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, User $account): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::UsersView);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::UsersCreate);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, User $account): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::UsersUpdate);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, User $account): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::UsersDelete);
    }

    /**
     * Возврат средств пользователю на его платёжное средство. Право отдельное
     * от изменения аккаунта: возврат двигает деньги наружу.
     */
    public function refund(User $user, User $account): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::UsersRefund);
    }

    /**
     * Просмотр галереи редактора изображений в карточке пользователя. Право
     * отдельное от карточки: галерея — личные файлы пользователя, а вкладка
     * работает только на чтение.
     */
    public function viewGallery(User $user, User $account): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::UsersViewGallery);
    }

    /**
     * Блокировка аккаунта. Последний обладатель системной роли не блокирует себя:
     * иначе административная часть осталась бы без доступа.
     */
    public function block(User $user, User $account): bool
    {
        if ($account->is($user) && $this->isLastAdministrator($user)) {
            return false;
        }

        return $this->isAllowed(user: $user, permission: Permission::UsersUpdate);
    }

    /**
     * Снятие блокировки.
     */
    public function unblock(User $user, User $account): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::UsersUpdate);
    }

    /**
     * Снятие системной роли с аккаунта. Последний её обладатель не снимает её с себя.
     */
    public function revokeAdministratorRole(User $user, User $account): bool
    {
        if ($account->is($user) && $this->isLastAdministrator($user)) {
            return false;
        }

        return $this->isAllowed(user: $user, permission: Permission::UsersUpdate);
    }
}

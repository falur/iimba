<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;

final class RolePolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::RolesViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Role $role): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::RolesView);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::RolesCreate);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Role $role): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::RolesUpdate);
    }

    /**
     * Переименование роли. Название системной роли не меняется ни у кого.
     */
    public function rename(User $user, Role $role): bool
    {
        if ($role->isAdministrator()) {
            return false;
        }

        return $this->isAllowed(user: $user, permission: Permission::RolesUpdate);
    }

    /**
     * Determine whether the user can delete the model.
     *
     * Системная роль не удаляется ни у кого: без неё административная часть
     * осталась бы без полного доступа.
     */
    public function delete(User $user, Role $role): bool
    {
        if ($role->isAdministrator()) {
            return false;
        }

        return $this->isAllowed(user: $user, permission: Permission::RolesDelete);
    }
}

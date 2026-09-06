<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;

/**
 * Общая часть правил доступа к ресурсам административной части: действие разрешено
 * обладателю системной роли либо обладателю конкретного права.
 *
 * Системная роль проверяется здесь, а не через `Gate::before`, потому что часть
 * запретов действует и на неё: роль администратора нельзя удалить и переименовать,
 * а последний её обладатель не снимает её с себя и не блокирует себя.
 */
abstract class ResourcePolicy
{
    /**
     * Есть ли у аккаунта право на действие.
     */
    protected function isAllowed(User $user, Permission $permission): bool
    {
        return $user->isAdministrator()
            || $user->checkPermissionTo(permission: $permission->value, guardName: Permission::GUARD);
    }

    /**
     * Единственный ли это оставшийся обладатель системной роли.
     */
    protected function isLastAdministrator(User $user): bool
    {
        if (! $user->isAdministrator()) {
            return false;
        }

        return User::query()
            ->whereHas(
                relation: 'roles',
                callback: fn ($query) => $query->whereKey(Role::ADMINISTRATOR_ID),
            )
            ->count() === 1;
    }
}

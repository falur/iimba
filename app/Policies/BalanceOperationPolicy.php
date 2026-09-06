<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\BalanceOperation;
use App\Models\User;

/**
 * Журнал денежных операций только читается: ошибочная операция исправляется
 * новой корректировкой, а не правкой или удалением записи.
 */
final class BalanceOperationPolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::BalanceOperationsViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, BalanceOperation $operation): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::BalanceOperationsView);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, BalanceOperation $operation): bool
    {
        return false;
    }

    public function delete(User $user, BalanceOperation $operation): bool
    {
        return false;
    }
}

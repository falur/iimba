<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\PaymentRefund;
use App\Models\User;

/**
 * Возвраты только читаются: запускает возврат отдельное действие карточки
 * пользователя, закрытое правом возврата средств, а дальше его судьбу решает
 * платёжный провайдер. Список открыт и тому, кто видит платежи, и тому, кто
 * вправе возвращать: обоим он нужен, чтобы понять судьбу денег.
 */
final class PaymentRefundPolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::PaymentsViewAny)
            || $this->isAllowed(user: $user, permission: Permission::UsersRefund);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, PaymentRefund $refund): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::PaymentsView)
            || $this->isAllowed(user: $user, permission: Permission::UsersRefund);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, PaymentRefund $refund): bool
    {
        return false;
    }

    public function delete(User $user, PaymentRefund $refund): bool
    {
        return false;
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Снятие блокировки. Доступ возвращается без дополнительных действий.
 */
final class UnblockUser
{
    use AsAction;

    public function handle(User $account, User $administrator): User
    {
        if (! $account->isBlocked()) {
            return $account;
        }

        $account->blocked_at = null;
        $account->save();

        return $account;
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Отзыв постоянного кода входа: признак снимается, код очищается,
 * и аккаунт возвращается к обычному входу по коду из письма.
 */
final class RevokePermanentLoginCode
{
    use AsAction;

    public function handle(User $account, User $administrator): User
    {
        $account->permanent_login_code = null;
        $account->permanent_login_code_enabled = false;
        $account->save();

        return $account;
    }
}

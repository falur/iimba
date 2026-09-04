<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Снятие пароля. Аккаунт остаётся обычным пользователем и заходит по коду,
 * но вход в административную часть ему закрыт.
 */
final class ClearUserPassword
{
    use AsAction;

    public function handle(User $account, User $administrator): User
    {
        $account->password = null;
        $account->save();

        Log::info('Пароль аккаунта снят.', [
            'user_id' => $account->getKey(),
            'administrator_id' => $administrator->getKey(),
        ]);

        return $account;
    }
}

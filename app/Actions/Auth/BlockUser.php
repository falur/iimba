<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Блокировка аккаунта: коды входа ему больше не отправляются, текущая сессия
 * прекращается на следующем запросе, вход в панель закрыт.
 */
final class BlockUser
{
    use AsAction;

    public function handle(User $account, User $administrator): User
    {
        if ($account->isBlocked()) {
            return $account;
        }

        $account->blocked_at = now();
        $account->save();

        Log::info('Аккаунт заблокирован.', [
            'user_id' => $account->getKey(),
            'administrator_id' => $administrator->getKey(),
        ]);

        return $account;
    }
}

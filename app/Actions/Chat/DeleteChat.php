<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Models\Chat;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Удаление чата пользователем. Чат исчезает из его списка, но остаётся
 * в системе: без переписки нельзя разобрать спорное списание.
 * Журнал денежных операций удаление не затрагивает.
 */
final class DeleteChat
{
    use AsAction;

    public function handle(Chat $chat): void
    {
        $chat->delete();
    }
}

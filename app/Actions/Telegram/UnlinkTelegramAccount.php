<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Models\User;
use App\Support\TelegramLinkTokens;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Отключение Telegram от аккаунта. Отключение — удаление записи подключения:
 * сообщения перестают приходить, а вход во встроенном приложении снова ведёт
 * на вход по коду.
 *
 * Действующий токен подключения гасится вместе с записью: иначе выданная перед
 * отключением ссылка подключила бы аккаунт обратно.
 */
final class UnlinkTelegramAccount
{
    use AsAction;

    public function __construct(private readonly TelegramLinkTokens $linkTokens) {}

    public function handle(User $account): void
    {
        $account->telegramAccount()->delete();
        $this->linkTokens->revoke($account->id);
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Models\User;
use App\Support\TelegramLinkTokens;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Выдача аккаунту одноразового токена подключения к боту. Токен уходит
 * стартовым параметром ссылки на бота: нажатие «Запустить» в Telegram заодно
 * даёт боту право писать человеку, которого одно открытие встроенного
 * приложения не гарантирует.
 *
 * Новый токен гасит прежний токен этого же аккаунта: иначе на один аккаунт
 * действовало бы сразу несколько пропусков.
 */
final class IssueLinkToken
{
    use AsAction;

    public function __construct(private readonly TelegramLinkTokens $linkTokens) {}

    public function handle(User $account): string
    {
        return $this->linkTokens->issue($account->id);
    }
}

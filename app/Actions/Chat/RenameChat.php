<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Models\Chat;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Переименование чата пользователем. После него название автоматически
 * больше не меняется.
 */
final class RenameChat
{
    use AsAction;

    public function handle(Chat $chat, string $title): Chat
    {
        $chat->title = Str::limit(value: trim($title), limit: Chat::TITLE_LENGTH, end: '');
        $chat->is_title_manual = true;
        $chat->save();

        return $chat;
    }
}

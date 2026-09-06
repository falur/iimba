<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Models\Chat;
use App\Models\ChatModel;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;

/**
 * Создание чата на выбранной модели. Название пока предварительное:
 * его заменит начало первого сообщения пользователя.
 */
final class CreateChat
{
    use AsAction;

    /** Название чата до первого сообщения. */
    public const string DEFAULT_TITLE = 'Новый чат';

    public function handle(User $user, ChatModel $chatModel): Chat
    {
        if (! $chatModel->isAvailableForNewRequests()) {
            throw new RuntimeException('Выбранная модель недоступна для новых запросов.');
        }

        $chat = new Chat;
        $chat->user_id = $user->id;
        $chat->chat_model_id = $chatModel->id;
        $chat->title = self::DEFAULT_TITLE;
        $chat->is_title_manual = false;
        $chat->context_depth = Chat::DEFAULT_CONTEXT_DEPTH;
        $chat->save();

        return $chat;
    }
}

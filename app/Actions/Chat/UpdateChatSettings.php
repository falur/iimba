<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Data\Chat\ChatSettingsData;
use App\Models\Chat;
use App\Models\ChatModel;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;

/**
 * Смена модели и глубины контекста. Изменение действует на последующие
 * сообщения: переписка и прошлые списания не пересчитываются.
 */
final class UpdateChatSettings
{
    use AsAction;

    public function handle(Chat $chat, ChatSettingsData $data): Chat
    {
        if ($data->chatModelId !== $chat->chat_model_id) {
            $chatModel = ChatModel::query()->findOrFail($data->chatModelId);

            if (! $chatModel->isAvailableForNewRequests()) {
                throw new RuntimeException('Выбранная модель недоступна для новых запросов.');
            }

            $chat->chat_model_id = $chatModel->id;
        }

        $chat->context_depth = $data->contextDepth;
        $chat->save();

        return $chat;
    }
}

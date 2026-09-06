<?php

declare(strict_types=1);

namespace Tests\Fixtures\PHPStan;

use App\Enums\ChatMessageRole;
use App\Enums\ChatMessageStatus;
use App\Models\Chat;
use App\Models\ChatMessage;

/**
 * Разбираемые правилом случаи. Файл не входит в анализируемые пути проекта
 * и существует только ради проверки самих правил.
 */
final class MassAssignmentFixture
{
    public function forbiddenConstructor(): ChatMessage
    {
        return new ChatMessage(['content' => 'текст']);
    }

    public function forbiddenFill(ChatMessage $message): void
    {
        $message->fill(['content' => 'текст']);
    }

    public function forbiddenModelUpdate(ChatMessage $message): void
    {
        $message->update(['content' => 'текст']);
    }

    public function forbiddenStaticCreate(): void
    {
        ChatMessage::create(['content' => 'текст']);
    }

    public function forbiddenBuilderCreate(): void
    {
        ChatMessage::query()->create(['content' => 'текст']);
    }

    public function forbiddenBuilderFirstOrNew(): void
    {
        ChatMessage::query()->firstOrNew(['content' => 'текст']);
    }

    public function forbiddenRelationCreate(Chat $chat): void
    {
        $chat->messages()->create(['content' => 'текст']);
    }

    public function forbiddenRelationCreateMany(Chat $chat): void
    {
        $chat->messages()->createMany([['content' => 'текст']]);
    }

    public function allowedMassUpdate(): void
    {
        ChatMessage::query()->where('content', '')->update(['content' => 'текст']);
    }

    public function allowedFactory(): void
    {
        ChatMessage::factory()->create(['content' => 'текст']);
    }

    public function allowedPropertyAssignment(Chat $chat): ChatMessage
    {
        $message = new ChatMessage;
        $message->chat_id = $chat->id;
        $message->role = ChatMessageRole::User;
        $message->content = 'текст';
        $message->status = ChatMessageStatus::Completed;
        $message->save();

        return $message;
    }
}

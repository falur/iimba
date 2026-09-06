<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ChatMessageRole;
use App\Enums\ChatMessageStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ChatMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Сообщение переписки. Ответ модели хранит расход токенов, себестоимость
 * и списанную сумму, а сообщение пользователя — только текст.
 *
 * @property int $id
 * @property int $chat_id
 * @property ChatMessageRole $role
 * @property string $content
 * @property int|null $chat_model_id
 * @property ChatMessageStatus $status
 * @property int|null $prompt_tokens
 * @property int|null $completion_tokens
 * @property int|null $provider_cost
 * @property int|null $charged_amount
 * @property string|null $provider_generation_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Chat $chat
 * @property-read ChatModel|null $chatModel
 */
#[Fillable([
    'chat_id',
    'role',
    'content',
    'chat_model_id',
    'status',
    'prompt_tokens',
    'completion_tokens',
    'provider_cost',
    'charged_amount',
    'provider_generation_id',
])]
final class ChatMessage extends Model
{
    /** @use HasFactory<ChatMessageFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => ChatMessageRole::class,
            'status' => ChatMessageStatus::class,
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'provider_cost' => 'integer',
            'charged_amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Chat, $this>
     */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }

    /**
     * Модель, которой получен этот ответ.
     *
     * @return BelongsTo<ChatModel, $this>
     */
    public function chatModel(): BelongsTo
    {
        return $this->belongsTo(ChatModel::class);
    }

    /**
     * Ответ ли это модели.
     */
    public function isAssistant(): bool
    {
        return $this->role === ChatMessageRole::Assistant;
    }

    /**
     * Попадает ли сообщение в контекст следующих запросов. Ответ, завершившийся
     * ошибкой без единого полученного токена, в контекст не идёт.
     */
    public function belongsInContext(): bool
    {
        if ($this->status !== ChatMessageStatus::Failed) {
            return true;
        }

        return $this->content !== '';
    }
}

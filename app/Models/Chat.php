<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Contracts\BelongsToUser;
use Carbon\CarbonImmutable;
use Database\Factories\ChatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Переписка пользователя с языковой моделью. Модель и глубина контекста —
 * настройки чата: их можно менять в любой момент, прошлые сообщения
 * от этого не меняются.
 *
 * @property int $id
 * @property int $user_id
 * @property int $chat_model_id
 * @property string $title
 * @property bool $is_title_manual
 * @property int $context_depth
 * @property CarbonImmutable|null $last_message_at
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read ChatModel $chatModel
 * @property-read Collection<int, ChatMessage> $messages
 */
#[Fillable([
    'user_id',
    'chat_model_id',
    'title',
    'is_title_manual',
    'context_depth',
    'last_message_at',
])]
final class Chat extends Model implements BelongsToUser
{
    /** @use HasFactory<ChatFactory> */
    use HasFactory, SoftDeletes;

    /** Наименьшая допустимая глубина контекста: каждое сообщение уходит само по себе. */
    public const int MIN_CONTEXT_DEPTH = 0;

    /** Наибольшая допустимая глубина контекста. */
    public const int MAX_CONTEXT_DEPTH = 20;

    /** Глубина контекста по умолчанию. */
    public const int DEFAULT_CONTEXT_DEPTH = 10;

    /** Сколько знаков первого сообщения попадает в автоматическое название. */
    public const int TITLE_LENGTH = 60;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_title_manual' => 'boolean',
            'context_depth' => 'integer',
            'last_message_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Текущая модель чата.
     *
     * @return BelongsTo<ChatModel, $this>
     */
    public function chatModel(): BelongsTo
    {
        return $this->belongsTo(ChatModel::class);
    }

    /**
     * @return HasMany<ChatMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    /**
     * Принадлежит ли чат этому аккаунту.
     */
    public function belongsToUser(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    /**
     * Меняется ли название автоматически по первому сообщению.
     */
    public function hasAutomaticTitle(): bool
    {
        return ! $this->is_title_manual;
    }
}

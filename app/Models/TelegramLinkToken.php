<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TelegramLinkTokenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Одноразовый код подключения к боту. Он уходит стартовым параметром ссылки
 * на бота: нажатие «Запустить» в Telegram заодно даёт боту право писать
 * человеку, которого одно открытие встроенного приложения не гарантирует.
 *
 * У аккаунта не больше одного живого кода: новый запрос гасит прежний,
 * и держит это уникальность на уровне базы. Обмен код удаляет, поэтому
 * по одной ссылке дважды не подключиться.
 *
 * Длина и состав ограничены Telegram: стартовый параметр ссылки — не длиннее
 * 64 знаков из латиницы, цифр, `_` и `-`.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable([
    'user_id',
    'token',
    'expires_at',
])]
final class TelegramLinkToken extends Model
{
    /** @use HasFactory<TelegramLinkTokenFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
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
     * Вышел ли срок годности. Просроченный код аккаунта не открывает
     * и для вызывающего неотличим от неизвестного.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}

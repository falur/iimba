<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TelegramAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Подключение аккаунта к телеграм-боту. Оно однозначно с обеих сторон:
 * у аккаунта не больше одного Telegram, у Telegram не больше одного аккаунта, —
 * и держат эту однозначность уникальности на уровне базы, а не проверки в коде.
 *
 * Идентификатор пользователя Telegram служит и адресом личного чата с ботом:
 * другого адреса у бота нет. Отметка молчания означает, что бот заблокирован
 * получателем: сообщения по такому подключению не отправляются, но вход
 * во встроенное приложение по нему работает по-прежнему.
 *
 * @property int $id
 * @property int $user_id
 * @property int $telegram_user_id
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $username
 * @property CarbonImmutable|null $muted_at
 * @property CarbonImmutable $linked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable([
    'user_id',
    'telegram_user_id',
    'first_name',
    'last_name',
    'username',
    'muted_at',
    'linked_at',
])]
final class TelegramAccount extends Model
{
    /** @use HasFactory<TelegramAccountFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'telegram_user_id' => 'integer',
            'muted_at' => 'datetime',
            'linked_at' => 'datetime',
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
     * Молчит ли подключение: бот заблокирован получателем, и сообщения по нему
     * не отправляются. Отметку ставит отказ Telegram при отправке, а снимает
     * обновление о возвращении бота в личный чат.
     */
    public function isMuted(): bool
    {
        return $this->muted_at !== null;
    }

    /**
     * Имя человека в Telegram: имя и фамилия, если они названы. Показывается
     * на странице профиля аккаунта и предзаполняет имя на шаге профиля.
     */
    public function displayName(): ?string
    {
        $name = trim(implode(separator: ' ', array: array_filter([$this->first_name, $this->last_name])));

        return $name === '' ? null : $name;
    }
}

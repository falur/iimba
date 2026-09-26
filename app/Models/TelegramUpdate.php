<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BotUpdateKind;
use Carbon\CarbonImmutable;
use Database\Factories\TelegramUpdateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Обновление бота, полученное опросом. Строка появляется до разбора, отметка
 * разбора ставится после, поэтому остановка службы посреди пачки оставляет
 * работу видимой, а следующий запуск доводит её до конца.
 *
 * Номер обновления уникален: одно и то же обновление приходит с ним сколько
 * угодно раз, и второй строки по нему не появится. Он же служит подтверждением
 * для Telegram — наибольший номер в таблице задаёт начало следующей порции.
 *
 * Вид пуст у обновлений, которые приложению не нужны: такая строка двигает
 * подтверждение, но действия не требует. Тело хранится ровно как пришло
 * и нужно для разбора происшествий постфактум.
 *
 * @property int $id
 * @property int $update_id
 * @property BotUpdateKind|null $kind
 * @property int|null $telegram_user_id
 * @property string|null $start_token
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $username
 * @property string $payload
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $processed_at
 */
#[Fillable([
    'update_id',
    'kind',
    'telegram_user_id',
    'start_token',
    'first_name',
    'last_name',
    'username',
    'payload',
    'received_at',
    'processed_at',
])]
final class TelegramUpdate extends Model
{
    /** @use HasFactory<TelegramUpdateFactory> */
    use HasFactory;

    /**
     * Штатных отметок у записи нет: время получения и время разбора —
     * собственные колонки, и подменять их общими значило бы хранить
     * одно и то же дважды.
     */
    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'update_id' => 'integer',
            'kind' => BotUpdateKind::class,
            'telegram_user_id' => 'integer',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * Разобрано ли обновление. Пустая отметка означает незавершённую работу:
     * такую строку берёт следующий круг опроса, и уборка её не трогает.
     */
    public function isProcessed(): bool
    {
        return $this->processed_at !== null;
    }
}

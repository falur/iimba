<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use Carbon\CarbonImmutable;
use Database\Factories\BalanceOperationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Запись журнала денежных операций. Журнал — источник истины: баланс
 * пользователя обязан совпадать с суммой операций, которые его двигают.
 * Ключ идемпотентности не даёт повторной доставке события списать дважды.
 *
 * @property int $id
 * @property int $user_id
 * @property BalanceOperationType $type
 * @property BalanceOperationDirection $direction
 * @property int $amount
 * @property BalanceOperationStatus $status
 * @property string $idempotency_key
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property int|null $provider_cost
 * @property int|null $author_id
 * @property string|null $reason
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read User|null $author
 */
#[Fillable([
    'user_id',
    'type',
    'direction',
    'amount',
    'status',
    'idempotency_key',
    'subject_type',
    'subject_id',
    'provider_cost',
    'author_id',
    'reason',
    'expires_at',
    'closed_at',
])]
final class BalanceOperation extends Model
{
    /** @use HasFactory<BalanceOperationFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BalanceOperationType::class,
            'direction' => BalanceOperationDirection::class,
            'status' => BalanceOperationStatus::class,
            'amount' => 'integer',
            'provider_cost' => 'integer',
            'expires_at' => 'datetime',
            'closed_at' => 'datetime',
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
     * Администратор, сделавший корректировку.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(related: User::class, foreignKey: 'author_id');
    }

    /**
     * Генерация, за которую сделана операция.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Действует ли удержание: эти средства недоступны для других операций.
     */
    public function isActiveHold(): bool
    {
        return $this->type === BalanceOperationType::Hold
            && $this->status === BalanceOperationStatus::Active;
    }

    /**
     * Истёк ли срок удержания.
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Сумма со знаком направления: так операция влияет на баланс.
     */
    public function signedAmount(): int
    {
        return $this->amount * $this->direction->sign();
    }
}

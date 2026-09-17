<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Платёж пополнения баланса. Хранит путь оплаты у провайдера — ожидание,
 * подтверждение, отказ, — а состоявшееся зачисление живёт записью журнала
 * операций со связью на этот платёж. Ключ идемпотентности один на оба:
 * он уходит заголовком в запрос создания платежа и становится ключом
 * операции журнала, поэтому дважды зачислить один платёж нельзя.
 *
 * @property int $id
 * @property int $user_id
 * @property int $amount
 * @property int|null $provider_fee
 * @property PaymentStatus $status
 * @property string $idempotency_key
 * @property string|null $provider_payment_id
 * @property string|null $confirmation_url
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read BalanceOperation|null $balanceOperation
 * @property-read Collection<int, PaymentRefund> $refunds
 */
#[Fillable([
    'user_id',
    'amount',
    'provider_fee',
    'status',
    'idempotency_key',
    'provider_payment_id',
    'confirmation_url',
    'cancellation_reason',
    'paid_at',
])]
final class Payment extends Model
{
    /**
     * Причина отмены, которую ставит само приложение: платёж не оплачен
     * за предельный срок ожидания. Остальные причины приходят от провайдера.
     */
    public const string EXPIRED_CANCELLATION_REASON = 'expired';

    /**
     * Причина отмены, которую ставит само приложение: провайдер не завёл платёж,
     * поэтому оплачивать нечего.
     */
    public const string PROVIDER_UNAVAILABLE_CANCELLATION_REASON = 'provider_unavailable';

    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'integer',
            'provider_fee' => 'integer',
            'paid_at' => 'datetime',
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
     * Зачисление, созданное подтверждённой оплатой этого платежа.
     *
     * @return MorphOne<BalanceOperation, $this>
     */
    public function balanceOperation(): MorphOne
    {
        return $this->morphOne(related: BalanceOperation::class, name: 'subject');
    }

    /**
     * Возвраты по этому платежу — и запущенные администратором, и сделанные
     * в кабинете провайдера.
     *
     * @return HasMany<PaymentRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }

    /**
     * Ждёт ли платёж подтверждения оплаты.
     */
    public function isPending(): bool
    {
        return $this->status->isPending();
    }

    /**
     * Вышел ли платёж за предельный срок ожидания: такой закрывается отменой
     * по сроку, сколько бы провайдер ни держал его открытым.
     */
    public function hasOutlivedLifetime(int $lifetimeMinutes): bool
    {
        return $this->created_at !== null
            && $this->created_at->addMinutes($lifetimeMinutes)->isPast();
    }
}

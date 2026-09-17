<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RefundOrigin;
use App\Enums\RefundStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentRefundFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Возврат средств по платежу. Хранит путь возврата у провайдера — ожидание,
 * исполнение, отказ, — а состоявшееся списание живёт записями журнала
 * операций со связью на этот возврат. Сумма списания делится на выплату,
 * уходящую на платёжное средство пользователя, и удержанную комиссию
 * провайдера за приём исходного платежа.
 *
 * @property int $id
 * @property int $payment_id
 * @property int $amount
 * @property int $payout_amount
 * @property int $fee_amount
 * @property RefundStatus $status
 * @property RefundOrigin $origin
 * @property string $idempotency_key
 * @property string|null $provider_refund_id
 * @property string|null $cancellation_reason
 * @property int|null $author_id
 * @property string|null $reason
 * @property CarbonImmutable|null $succeeded_at
 * @property CarbonImmutable|null $long_wait_reported_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Payment $payment
 * @property-read User|null $author
 */
#[Fillable([
    'payment_id',
    'amount',
    'payout_amount',
    'fee_amount',
    'status',
    'origin',
    'idempotency_key',
    'provider_refund_id',
    'cancellation_reason',
    'author_id',
    'reason',
    'succeeded_at',
    'long_wait_reported_at',
])]
final class PaymentRefund extends Model
{
    /**
     * Причина отмены, которую ставит само приложение: администратор закрыл
     * возврат, который до ЮKassa не дошёл и уже не дойдёт. Единственная
     * собственная причина отмены во всём возврате — остальные приходят
     * от ЮKassa её же словами, и спутать их нельзя.
     */
    public const string ADMINISTRATOR_CANCELLATION_REASON = 'canceled_by_administrator';

    /** @use HasFactory<PaymentRefundFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RefundStatus::class,
            'origin' => RefundOrigin::class,
            'amount' => 'integer',
            'payout_amount' => 'integer',
            'fee_amount' => 'integer',
            'succeeded_at' => 'datetime',
            'long_wait_reported_at' => 'datetime',
        ];
    }

    /**
     * Платёж, по которому идёт возврат.
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Администратор, запустивший возврат. У возврата из кабинета провайдера
     * автора нет.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(related: User::class, foreignKey: 'author_id');
    }

    /**
     * Записи журнала, созданные этим возвратом: выплата и удержанная комиссия.
     *
     * @return MorphMany<BalanceOperation, $this>
     */
    public function balanceOperations(): MorphMany
    {
        return $this->morphMany(related: BalanceOperation::class, name: 'subject');
    }

    /**
     * Ждёт ли возврат исполнения провайдером.
     */
    public function isPending(): bool
    {
        return $this->status->isPending();
    }

    /**
     * Дошёл ли возврат до провайдера. У дошедшего судьбу решает досверка,
     * и закрывать его отменой самостоятельно приложению нечем: он мог быть
     * создан и исполниться.
     */
    public function hasReachedProvider(): bool
    {
        return $this->provider_refund_id !== null;
    }

    /**
     * Пора ли сообщить о зависшем возврате. Истинна ровно один раз за жизнь
     * возврата: перешагнув порог, он остаётся за ним навсегда — срока
     * у возврата нет, и состояние его не меняется, — поэтому повтор
     * отсекает отметка о том, что о зависании уже сообщили.
     */
    public function needsLongWaitReport(int $thresholdMinutes): bool
    {
        return $this->long_wait_reported_at === null
            && $this->hasBeenPendingLongerThan($thresholdMinutes);
    }

    /**
     * Висит ли возврат в ожидании дольше порога. Срока у возврата нет —
     * закрыть его по таймауту значило бы разморозить средства, которые
     * вот-вот уйдут, — поэтому порог даёт только предупреждение.
     */
    private function hasBeenPendingLongerThan(int $thresholdMinutes): bool
    {
        return $this->created_at !== null
            && $this->created_at->addMinutes($thresholdMinutes)->isPast();
    }
}

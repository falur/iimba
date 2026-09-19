<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\RefundStateData;
use App\Models\PaymentRefund;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Снятие с ожидания возврата, который до провайдера не дошёл и уже не дойдёт.
 * Единственное место, где отмену ставит не провайдер: обычную отмену приложение
 * принимает только его вердиктом, а неизвестный исход запроса держит возврат
 * в ожидании бессрочно — срока у его удержания нет, и без этого выхода
 * замороженные средства не снял бы никто.
 *
 * Возврат, дошедший до провайдера, сюда не попадает: у него есть идентификатор
 * возврата, судьбу такого возврата узнаёт досверка, и закрыть его руками значило
 * бы вернуть удержание по деньгам, которые пользователю уже ушли. Проверка идёт
 * под блокировкой записи: между решением администратора и отменой возврат мог
 * уйти провайдеру задачей отправки.
 *
 * Причина отмены сохраняется своя, а не провайдера: администратор должен
 * отличать собственное решение от вердикта ЮKassa.
 */
final class CancelUnsentRefund
{
    use AsAction;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly ApplyRefundState $applyRefundState,
    ) {}

    /**
     * Возвращает признак того, что возврат закрыт отменой, а удержание
     * под него возвращено.
     */
    public function handle(int $refundId): bool
    {
        return $this->connection->transaction(function () use ($refundId): bool {
            $refund = PaymentRefund::query()->whereKey($refundId)->lockForUpdate()->first();

            if (! $refund instanceof PaymentRefund || ! $refund->isPending() || $refund->hasReachedProvider()) {
                return false;
            }

            $this->applyRefundState->handle(
                refundId: $refund->id,
                state: RefundStateData::canceled(
                    cancellationReason: PaymentRefund::ADMINISTRATOR_CANCELLATION_REASON,
                ),
            );

            return true;
        });
    }
}

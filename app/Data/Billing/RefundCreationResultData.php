<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\RefundStatus;
use Spatie\LaravelData\Data;

/**
 * Ответ провайдера на создание возврата. Наружу исключением не выходит ничего:
 * неизвестный исход запроса приходит состоянием ответа. Отказом в возврате
 * такой исход не считается: отказ провайдер отдаёт разобранным ответом
 * с состоянием возврата «отменён» и причиной, а обрыв, таймаут и любая
 * HTTP-ошибка означают только, что исход неизвестен, — возврат при них мог
 * быть создан и остаётся в ожидании до повтора тем же ключом идемпотентности.
 */
final class RefundCreationResultData extends Data
{
    /**
     * @param  bool  $isProviderAvailable  ответ провайдера получен и понят
     * @param  string|null  $providerRefundId  идентификатор возврата у провайдера
     * @param  string|null  $cancellationReason  причина отказа, названная провайдером
     */
    public function __construct(
        public bool $isProviderAvailable,
        public ?string $providerRefundId = null,
        public ?RefundStatus $status = null,
        public ?string $cancellationReason = null,
    ) {}

    /**
     * Провайдер разобрал запрос и назвал состояние возврата. Состояние
     * «отменён» приходит этим же ответом: отказ в возврате — нехватка средств
     * на счёте магазина, истёкший срок платежа, отклонение банком — провайдер
     * отдаёт успешным ответом с причиной, а не ошибкой запроса.
     */
    public static function created(
        string $providerRefundId,
        RefundStatus $status,
        ?string $cancellationReason = null,
    ): self {
        return new self(
            isProviderAvailable: true,
            providerRefundId: $providerRefundId,
            status: $status,
            cancellationReason: $cancellationReason,
        );
    }

    /**
     * Исход запроса неизвестен: ответа не было, провайдер ответил ошибкой
     * или прислал непонятный ответ. Возврат при этом мог быть создан, поэтому
     * отменять его нельзя: удержание осталось бы снятым по деньгам, которые
     * пользователю уже ушли. Ошибка запроса исключением из этого правила
     * не становится: «сумма больше доступной к возврату» проходит после отмены
     * соседнего возврата по тому же платежу, отказ в правах чинится ключом,
     * а ошибочная отмена стоит двойной выплаты и необратима.
     */
    public static function providerUnavailable(): self
    {
        return new self(isProviderAvailable: false);
    }
}

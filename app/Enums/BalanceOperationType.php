<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Вид записи журнала денежных операций. Журнал — источник истины: баланс
 * пользователя производен от него и в обход журнала не меняется.
 */
enum BalanceOperationType: string
{
    /** Пополнение баланса. */
    case TopUp = 'top_up';

    /** Удержание под начатую операцию: баланс не двигает, доступный остаток уменьшает. */
    case Hold = 'hold';

    /** Возврат удержания: баланс не двигает, доступный остаток возвращает. */
    case HoldRelease = 'hold_release';

    /** Списание фактической стоимости. */
    case Charge = 'charge';

    /** Корректировка администратором с обязательной причиной. */
    case Adjustment = 'adjustment';

    /**
     * Уточнение списания по сверке с фактическим счётом провайдера: недостача
     * дописывается, переплата возвращается. Его делает сверка, а не человек,
     * поэтому ни автора, ни причины у него нет.
     */
    case Reconciliation = 'reconciliation';

    /** Возврат средств на платёжное средство пользователя: сумма выплаты. */
    case Refund = 'refund';

    /**
     * Комиссия платёжного провайдера за приём исходного платежа, удержанная
     * при возврате: вернувшийся платёж стоит нам ровно её. Название говорит
     * пользователю, чья это комиссия и за что она взята.
     */
    case RefundFee = 'refund_fee';

    /**
     * Название вида для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::TopUp => 'Пополнение',
            self::Hold => 'Удержание',
            self::HoldRelease => 'Возврат удержания',
            self::Charge => 'Списание',
            self::Adjustment => 'Корректировка',
            self::Reconciliation => 'Уточнение',
            self::Refund => 'Возврат',
            self::RefundFee => 'Комиссия ЮKassa за приём платежа',
        };
    }

    /**
     * Двигает ли операция баланс. Удержание и его возврат баланс не трогают:
     * они меняют только доступный остаток.
     */
    public function movesBalance(): bool
    {
        return match ($this) {
            self::TopUp, self::Charge, self::Adjustment, self::Reconciliation,
            self::Refund, self::RefundFee => true,
            self::Hold, self::HoldRelease => false,
        };
    }

    /**
     * Показывается ли операция пользователю в истории. Удержания и их возвраты —
     * внутренний механизм и в историю не попадают.
     */
    public function isVisibleToUser(): bool
    {
        return match ($this) {
            self::TopUp, self::Charge, self::Adjustment, self::Reconciliation,
            self::Refund, self::RefundFee => true,
            self::Hold, self::HoldRelease => false,
        };
    }

    /**
     * Ссылается ли операция в истории пользователя на генерацию, за которую
     * сделана: уточнение по сверке показывается так же, как списание.
     */
    public function refersToGeneration(): bool
    {
        return match ($this) {
            self::Charge, self::Reconciliation => true,
            self::TopUp, self::Hold, self::HoldRelease, self::Adjustment,
            self::Refund, self::RefundFee => false,
        };
    }
}

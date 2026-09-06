<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Состояние модели у провайдера по данным последней синхронизации.
 * Недоступная у провайдера модель не годится для новых запросов,
 * но переписка на ней остаётся доступной для чтения.
 */
enum ChatModelProviderStatus: string
{
    /** Провайдер отдаёт модель и её цены. */
    case Available = 'available';

    /** Провайдер объявил модель устаревшей. */
    case Deprecated = 'deprecated';

    /** Модели нет в ответе провайдера. */
    case Missing = 'missing';

    /**
     * Название состояния для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::Available => 'Доступна',
            self::Deprecated => 'Устарела',
            self::Missing => 'Недоступна',
        };
    }

    /**
     * Годится ли модель в таком состоянии для нового запроса.
     */
    public function isUsable(): bool
    {
        return $this === self::Available;
    }
}

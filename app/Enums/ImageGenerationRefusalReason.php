<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Почему генерация не запустилась. Отказ виден пользователю: он объясняет
 * причину и её меру — недостающую сумму либо число занятых мест.
 */
enum ImageGenerationRefusalReason: string
{
    /** Модель больше не принимает новые запросы. */
    case ModelUnavailable = 'model_unavailable';

    /** Исчерпан предел одновременных генераций. */
    case ConcurrencyLimit = 'concurrency_limit';

    /** Доступного баланса не хватает на удержание. */
    case InsufficientFunds = 'insufficient_funds';

    /** Режиму изменения не передано исходное изображение. */
    case SourceImageMissing = 'source_image_missing';

    /**
     * Формулировка причины для пользователя.
     */
    public function label(): string
    {
        return match ($this) {
            self::ModelUnavailable => 'Модель недоступна — выберите другую',
            self::ConcurrencyLimit => 'Дождитесь окончания начатых генераций',
            self::InsufficientFunds => 'Недостаточно средств на балансе',
            self::SourceImageMissing => 'Добавьте исходное изображение',
        };
    }
}

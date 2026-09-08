<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Почему генерация медиа не запустилась. Отказ виден пользователю: он объясняет
 * причину и её меру — недостающую сумму либо число занятых мест. Предусловия
 * запуска у изображений и видео одни и те же, поэтому перечисление общее.
 */
enum MediaGenerationRefusalReason: string
{
    /** Модель больше не принимает новые запросы. */
    case ModelUnavailable = 'model_unavailable';

    /** Исчерпан предел одновременных генераций. */
    case ConcurrencyLimit = 'concurrency_limit';

    /** Доступного баланса не хватает на удержание. */
    case InsufficientFunds = 'insufficient_funds';

    /** Режиму, которому нужен исходный файл, он не передан. */
    case SourceFileMissing = 'source_file_missing';

    /**
     * Формулировка причины для пользователя.
     */
    public function label(): string
    {
        return match ($this) {
            self::ModelUnavailable => 'Модель недоступна — выберите другую',
            self::ConcurrencyLimit => 'Дождитесь окончания начатых генераций',
            self::InsufficientFunds => 'Недостаточно средств на балансе',
            self::SourceFileMissing => 'Добавьте исходный файл',
        };
    }
}

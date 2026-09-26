<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Почему генерация медиа не запустилась. Отказ виден пользователю: он объясняет
 * причину и её меру — недостающую сумму либо число занятых мест. Предусловия
 * запуска у медиа-доменов общие, поэтому перечисление одно на всех; свои
 * причины есть только у аудио — голос и предел длины текста.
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

    /** Выбранный голос модель больше не предлагает. */
    case VoiceUnavailable = 'voice_unavailable';

    /** Текст длиннее предела, объявленного схемой модели. */
    case PromptTooLong = 'prompt_too_long';

    /** Длительность загруженной записи прочитать не удалось: цену объявить нечем. */
    case SourceAudioUnreadable = 'source_audio_unreadable';

    /** Исходный файл длиннее того, что модель берёт за один запуск. */
    case SourceFileTooLong = 'source_file_too_long';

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
            self::VoiceUnavailable => 'Голос недоступен — выберите другой',
            self::PromptTooLong => 'Текст длиннее, чем принимает модель',
            self::SourceAudioUnreadable => 'Запись не прочитана — попробуйте другой файл',
            self::SourceFileTooLong => 'Исходный файл длиннее, чем принимает модель',
        };
    }
}

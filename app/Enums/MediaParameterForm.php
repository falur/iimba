<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * В какой форме значение параметра уходит провайдеру. Одну и ту же длительность
 * один эндпоинт объявляет строкой `"15"`, другой — числом 15, и посланное
 * не в той форме провайдер отклоняет, поэтому форму несёт сам запрос.
 *
 * `Auto` оставляет выбор реализации провайдера: она выводит форму из самого
 * значения — пара сторон становится объектом, `true` и `false` булевым,
 * запись из одних цифр числом, остальное строкой.
 */
enum MediaParameterForm: string
{
    /** Форму выводит реализация провайдера по самому значению. */
    case Auto = 'auto';

    /** Строка, даже если значение состоит из одних цифр. */
    case Text = 'text';

    /** Целое число. */
    case Number = 'number';

    /** Булев признак. */
    case Flag = 'flag';

    /**
     * Форма значения по типу, объявленному схемой входа модели.
     */
    public static function forSchemaType(bool $isInteger, bool $isBoolean): self
    {
        return match (true) {
            $isBoolean => self::Flag,
            $isInteger => self::Number,
            default => self::Text,
        };
    }
}

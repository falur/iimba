<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Чем модель изменения аудио задаёт место работы: сколько секунд достроить
 * к записи или какой её участок переделать. Пара чисел у обеих форм одна
 * и та же, а смысл разный, и объявляет его запись каталога — схема входа
 * называет эти поля по-своему у каждой модели.
 */
enum AudioRangeForm: string
{
    /** Сколько секунд достроить до начала и после конца записи. */
    case Extension = 'extension';

    /** С какой по какую секунду записи переделать. */
    case Segment = 'segment';

    /**
     * Подпись первого числа.
     */
    public function startLabel(): string
    {
        return match ($this) {
            self::Extension => 'Достроить до начала, с',
            self::Segment => 'Начало участка, с',
        };
    }

    /**
     * Подпись второго числа.
     */
    public function endLabel(): string
    {
        return match ($this) {
            self::Extension => 'Достроить после конца, с',
            self::Segment => 'Конец участка, с',
        };
    }

    /**
     * Обязана ли пара чисел идти по возрастанию. У участка конец позже
     * начала, а достройка до и после друг с другом не связана.
     */
    public function requiresOrder(): bool
    {
        return $this === self::Segment;
    }
}

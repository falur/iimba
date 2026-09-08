<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Параметр генерации видео, который приложение умеет показать и оценить.
 * Прочие параметры схемы входа модели отбрасываются и в запрос не уходят:
 * провайдер применяет к ним свои значения по умолчанию.
 */
enum VideoParameter: string
{
    /** Длительность ролика в секундах: от неё зависит цена у моделей за секунду. */
    case Duration = 'duration';

    /** Разрешение результата: у части моделей от него зависит цена. */
    case Resolution = 'resolution';

    /** Соотношение сторон результата. */
    case AspectRatio = 'aspect_ratio';

    /** Звук в ролике: у части моделей он тарифицируется отдельно. */
    case GenerateAudio = 'generate_audio';

    /**
     * Название параметра для интерфейса.
     */
    public function label(): string
    {
        return match ($this) {
            self::Duration => 'Длительность',
            self::Resolution => 'Разрешение',
            self::AspectRatio => 'Соотношение сторон',
            self::GenerateAudio => 'Звук',
        };
    }
}

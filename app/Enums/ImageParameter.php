<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Параметр генерации, который приложение умеет показать и оценить.
 * Прочие параметры схемы входа модели отбрасываются и в запрос не уходят:
 * провайдер применяет к ним свои значения по умолчанию.
 */
enum ImageParameter: string
{
    /** Соотношение сторон результата. */
    case AspectRatio = 'aspect_ratio';

    /** Размер результата: пресет провайдера либо явная пара сторон. */
    case ImageSize = 'image_size';

    /** Разрешение результата: задаёт длинную сторону. */
    case Resolution = 'resolution';

    /** Число изображений за одну генерацию. */
    case NumImages = 'num_images';

    /** Формат файла результата. */
    case OutputFormat = 'output_format';

    /** Режим отрисовки: у некоторых моделей от него зависит цена. */
    case RenderingSpeed = 'rendering_speed';

    /** Качество результата: у некоторых моделей от него зависит цена. */
    case Quality = 'quality';

    /**
     * Название параметра для интерфейса.
     */
    public function label(): string
    {
        return match ($this) {
            self::AspectRatio => 'Соотношение сторон',
            self::ImageSize => 'Размер изображения',
            self::Resolution => 'Разрешение',
            self::NumImages => 'Количество изображений',
            self::OutputFormat => 'Формат файла',
            self::RenderingSpeed => 'Режим отрисовки',
            self::Quality => 'Качество',
        };
    }

    /**
     * Выбирает ли параметр значение из списка допустимых. Число изображений
     * задаётся не списком, а верхней границей модели.
     */
    public function isSelectable(): bool
    {
        return $this !== self::NumImages;
    }
}

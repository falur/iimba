<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Режим работы модели видео. У провайдера создание по тексту, оживление
 * изображения и изменение видео — разные эндпоинты со своими ценами
 * и параметрами, поэтому режим является свойством записи каталога,
 * а не выбором внутри неё.
 */
enum VideoGenerationMode: string
{
    /** Ролик генерируется по одному текстовому промпту. */
    case TextToVideo = 'text_to_video';

    /** К промпту добавляется исходное изображение. */
    case ImageToVideo = 'image_to_video';

    /** К промпту добавляется исходный ролик. */
    case VideoToVideo = 'video_to_video';

    /**
     * Название режима для интерфейса.
     */
    public function label(): string
    {
        return match ($this) {
            self::TextToVideo => 'Создание по тексту',
            self::ImageToVideo => 'Оживление изображения',
            self::VideoToVideo => 'Изменение видео',
        };
    }

    /**
     * Нужен ли режиму исходный файл.
     */
    public function requiresSourceFile(): bool
    {
        return $this !== self::TextToVideo;
    }

    /**
     * Принимает ли режим исходным файлом ролик, а не изображение: от этого
     * зависят и допустимые типы загрузки, и то, из какой истории берётся
     * готовый результат.
     */
    public function requiresSourceVideo(): bool
    {
        return $this === self::VideoToVideo;
    }
}

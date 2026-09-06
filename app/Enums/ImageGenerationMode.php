<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Режим работы модели изображений. У провайдера создание и изменение —
 * разные эндпоинты со своими ценами, поэтому режим является свойством
 * записи каталога, а не выбором внутри неё.
 */
enum ImageGenerationMode: string
{
    /** Изображение генерируется по одному текстовому промпту. */
    case TextToImage = 'text_to_image';

    /** К промпту добавляется исходное изображение. */
    case ImageEdit = 'image_edit';

    /**
     * Название режима для интерфейса.
     */
    public function label(): string
    {
        return match ($this) {
            self::TextToImage => 'Создание',
            self::ImageEdit => 'Изменение',
        };
    }

    /**
     * Нужно ли режиму исходное изображение.
     */
    public function requiresSourceImage(): bool
    {
        return $this === self::ImageEdit;
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Единица тарификации модели изображений. Цена за единицу хранится
 * в тысячных долях копейки, а число единиц считается по параметрам генерации.
 */
enum ImageBillingUnit: string
{
    /** Провайдер берёт плату за каждое изображение. */
    case Image = 'image';

    /** Провайдер берёт плату за миллион пикселей результата. */
    case Megapixel = 'megapixel';

    /**
     * Название единицы для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::Image => 'За изображение',
            self::Megapixel => 'За мегапиксель',
        };
    }

    /**
     * Нужен ли для расчёта размер изображения. Модель, размер которой
     * из параметров не выводится, в каталог не импортируется.
     */
    public function requiresImageSize(): bool
    {
        return $this === self::Megapixel;
    }
}

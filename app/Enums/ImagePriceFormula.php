<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Вид формулы количества единиц тарификации. Цену за единицу даёт провайдер,
 * а число единиц приложение выводит из выбранных параметров: провайдер
 * публикует свою формулу только текстом на странице модели.
 */
enum ImagePriceFormula: string
{
    /** Единиц столько же, сколько изображений результата. */
    case PerImage = 'per_image';

    /** Единиц столько, сколько мегапикселей в изображениях результата. */
    case PerArea = 'per_area';

    /** Число единиц изображения задано ступенью по его площади. */
    case PerAreaSteps = 'per_area_steps';

    /** Первая единица целая, каждая следующая — своей долей. */
    case FirstPlusExtra = 'first_plus_extra';

    /** Число единиц задано таблицей по сочетанию значений параметров. */
    case Matrix = 'matrix';

    /**
     * Название формулы для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::PerImage => 'за изображение',
            self::PerArea => 'за площадь результата',
            self::PerAreaSteps => 'ступенями по площади результата',
            self::FirstPlusExtra => 'первая единица целиком, следующие долей',
            self::Matrix => 'таблицей по сочетанию параметров',
        };
    }

    /**
     * Нужен ли формуле размер изображения. Модель, размер которой
     * из параметров не выводится, такую формулу посчитать не даёт.
     */
    public function requiresImageSize(): bool
    {
        return match ($this) {
            self::PerArea, self::PerAreaSteps, self::FirstPlusExtra => true,
            self::PerImage, self::Matrix => false,
        };
    }
}

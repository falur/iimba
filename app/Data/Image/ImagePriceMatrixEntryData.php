<?php

declare(strict_types=1);

namespace App\Data\Image;

use Spatie\LaravelData\Data;

/**
 * Строка ценовой таблицы: цена изображения при заданном сочетании значений
 * параметров. Так тарифицируются модели, у которых цена не выводится
 * из площади — например, задана таблицей «размер × качество».
 */
final class ImagePriceMatrixEntryData extends Data
{
    /**
     * @param  array<string, string>  $conditions  параметр генерации и его значение
     * @param  int  $price  цена за изображение в тысячных долях копейки
     */
    public function __construct(
        public array $conditions,
        public int $price,
    ) {}

    /**
     * Подходит ли строка выбранным значениям параметров: совпасть должны все
     * условия строки.
     *
     * @param  array<string, string>  $values  выбранные значения параметров
     */
    public function matches(array $values): bool
    {
        foreach ($this->conditions as $parameter => $expected) {
            if (($values[$parameter] ?? null) !== $expected) {
                return false;
            }
        }

        return $this->conditions !== [];
    }
}

<?php

declare(strict_types=1);

namespace App\Data\Image;

use Spatie\LaravelData\Data;

/**
 * Строка таблицы количества единиц: сколько единиц тарификации стоит
 * изображение при заданном сочетании значений параметров. Так тарифицируются
 * модели, у которых число единиц не выводится из площади — например, задано
 * таблицей «размер × качество».
 */
final class ImagePriceMatrixEntryData extends Data
{
    /**
     * @param  array<string, string>  $conditions  параметр генерации и его значение
     * @param  int  $units  число единиц тарификации в тысячных долях единицы
     */
    public function __construct(
        public array $conditions,
        public int $units,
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

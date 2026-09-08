<?php

declare(strict_types=1);

namespace App\Data\Video;

use Spatie\LaravelData\Data;

/**
 * Множитель количества единиц для сочетания значений параметров. У части
 * моделей цена зависит сразу от двух настроек — разрешения и звука, — и одним
 * множителем на параметр такую цену не выразить: у Veo 3.1 звук удваивает цену
 * на 720p и 1080p, а на 4K добавляет лишь половину.
 */
final class VideoPriceCombinationData extends Data
{
    /**
     * @param  array<string, string>  $conditions  значения параметров, при которых множитель применяется
     * @param  int  $factor  коэффициент в тысячных долях
     */
    public function __construct(
        public array $conditions,
        public int $factor,
    ) {}

    /**
     * Подходит ли сочетание под выбранные значения параметров.
     *
     * @param  array<string, string>  $values  выбранные значения по имени параметра
     */
    public function matches(array $values): bool
    {
        foreach ($this->conditions as $parameter => $value) {
            if (($values[$parameter] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }
}

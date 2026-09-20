<?php

declare(strict_types=1);

namespace App\Data\Audio;

use App\Enums\AudioPriceFormula;
use Spatie\LaravelData\Data;

/**
 * Формула количества единиц тарификации аудио. Цену за единицу и название
 * единицы даёт провайдер, а формулу он публикует только текстом на странице
 * модели, поэтому она задаётся перечнем приложения, а синхронизация переносит
 * её в каталог.
 *
 * Ожидаемые единица и цена провайдера нужны только сверке: расхождение
 * с пришедшим расчёт не меняет и модель из каталога не убирает.
 */
final class AudioPriceRuleData extends Data
{
    /**
     * @param  string  $expectedUnit  ожидаемое название единицы у провайдера
     * @param  int  $expectedUnitPrice  ожидаемая цена за единицу в тысячных долях копейки
     */
    public function __construct(
        public AudioPriceFormula $formula,
        public string $expectedUnit,
        public int $expectedUnitPrice,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Data\Video;

use App\Enums\VideoPriceFormula;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Формула количества единиц тарификации видео. Цену за единицу и название
 * единицы даёт провайдер, а формулу он публикует только текстом на странице
 * модели, поэтому она задаётся настройкой приложения, а синхронизация
 * переносит её в каталог.
 *
 * Множители заданы в тысячных долях и считаются от цены, которую провайдер
 * отдаёт машиночитаемо: с ценой на его же странице она совпадает не всегда.
 * Ожидаемые единица и цена провайдера нужны только сверке: их расхождение
 * с пришедшим расчёт не меняет.
 */
final class VideoPriceRuleData extends Data
{
    /**
     * @param  string  $expectedUnit  ожидаемое название единицы у провайдера
     * @param  int  $expectedUnitPrice  ожидаемая цена за единицу в тысячных долях копейки
     * @param  array<int, VideoPriceMultiplierData>  $multipliers  множители по значению параметра
     * @param  array<int, VideoPriceCombinationData>  $combinations  множители по сочетанию значений параметров
     * @param  int  $factor  постоянный множитель в тысячных долях: цена провайдера в API разошлась с его же тарифом
     * @param  int  $framesPerSecond  частота кадров, по которой провайдер считает токены результата
     * @param  array<string, array<int, string>>  $values  значения параметров, цену которых приложение знает
     */
    public function __construct(
        public VideoPriceFormula $formula,
        public string $expectedUnit,
        public int $expectedUnitPrice,
        #[DataCollectionOf(VideoPriceMultiplierData::class)]
        public array $multipliers = [],
        #[DataCollectionOf(VideoPriceCombinationData::class)]
        public array $combinations = [],
        public int $factor = VideoPriceMultiplierData::NEUTRAL_FACTOR,
        public int $framesPerSecond = 0,
        public array $values = [],
    ) {}

    /**
     * Множитель сочетания выбранных значений в тысячных долях. Сочетания,
     * которого в правиле нет, цену не меняют.
     *
     * @param  array<string, string>  $values  выбранные значения по имени параметра
     */
    public function combinationFactor(array $values): int
    {
        foreach ($this->combinations as $combination) {
            if ($combination->matches($values)) {
                return $combination->factor;
            }
        }

        return VideoPriceMultiplierData::NEUTRAL_FACTOR;
    }
}

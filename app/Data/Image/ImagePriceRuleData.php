<?php

declare(strict_types=1);

namespace App\Data\Image;

use App\Enums\ImageBillingUnit;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Правило расчёта цены генерации у провайдера. Провайдер публикует формулу
 * только текстом на странице модели, поэтому правило задаётся настройкой
 * приложения, а синхронизация переносит его в каталог.
 *
 * Цены хранятся в тысячных долях копейки: `price` — цена единицы тарификации,
 * `firstPrice` — цена первой единицы, если она отличается. Ступени задают цену
 * по площади результата, множители — надбавку за значение параметра, а признак
 * учёта входа включает в счёт мегапиксели исходного изображения.
 */
final class ImagePriceRuleData extends Data
{
    /**
     * @param  array<int, ImagePriceTierData>  $tiers  ступени цены по площади результата
     * @param  array<int, ImagePriceMultiplierData>  $multipliers  множители по значению параметра
     * @param  array<int, ImagePriceMatrixEntryData>  $matrix  цены по сочетанию значений параметров
     * @param  array<string, array<int, string>>  $values  значения параметров, цену которых приложение знает
     * @param  int|null  $inputPrice  цена входного изображения, если провайдер тарифицирует его отдельно
     */
    public function __construct(
        public ImageBillingUnit $unit,
        public int $price,
        public ?int $firstPrice = null,
        #[DataCollectionOf(ImagePriceTierData::class)]
        public array $tiers = [],
        #[DataCollectionOf(ImagePriceMultiplierData::class)]
        public array $multipliers = [],
        public bool $countsInput = false,
        #[DataCollectionOf(ImagePriceMatrixEntryData::class)]
        public array $matrix = [],
        public array $values = [],
        public ?int $inputPrice = null,
    ) {}

    /**
     * Цена изображения по ценовой таблице или `null`, если сочетание значений
     * в таблице не описано.
     *
     * @param  array<string, string>  $values  выбранные значения параметров
     */
    public function priceForValues(array $values): ?int
    {
        foreach ($this->matrix as $entry) {
            if ($entry->matches($values)) {
                return $entry->price;
            }
        }

        return null;
    }

    /**
     * Цена первой единицы тарификации: у части моделей она дороже последующих.
     */
    public function firstUnitPrice(): int
    {
        return $this->firstPrice ?? $this->price;
    }

    /**
     * Цена изображения такой площади по ступеням; без ступеней — базовая цена.
     */
    public function priceForArea(int $pixels): int
    {
        foreach ($this->tiers as $tier) {
            if ($tier->covers($pixels)) {
                return $tier->price;
            }
        }

        return $this->tiers === [] ? $this->price : $this->highestTierPrice();
    }

    /**
     * Наибольшая цена среди ступеней: результат крупнее всех ступеней
     * оценивается по самой дорогой, чтобы не занизить счёт.
     */
    private function highestTierPrice(): int
    {
        $price = $this->price;

        foreach ($this->tiers as $tier) {
            $price = max($price, $tier->price);
        }

        return $price;
    }
}

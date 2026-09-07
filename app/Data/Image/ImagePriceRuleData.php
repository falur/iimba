<?php

declare(strict_types=1);

namespace App\Data\Image;

use App\Enums\ImagePriceFormula;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Формула количества единиц тарификации. Цену за единицу и название единицы
 * даёт провайдер, а формулу он публикует только текстом на странице модели,
 * поэтому она задаётся настройкой приложения, а синхронизация переносит её
 * в каталог.
 *
 * Ступени и значения таблицы заданы в тысячных долях единицы, множители —
 * в тысячных долях. Ожидаемые единица и цена провайдера нужны только сверке:
 * их расхождение с пришедшим расчёт не меняет.
 */
final class ImagePriceRuleData extends Data
{
    /** Доля единицы, в которой заданы ступени и значения таблицы. */
    public const int UNIT_SCALE = 1000;

    /**
     * @param  string  $expectedUnit  ожидаемое название единицы у провайдера
     * @param  int  $expectedUnitPrice  ожидаемая цена за единицу в тысячных долях копейки
     * @param  bool  $roundsAreaUp  округляет ли провайдер площадь вверх до целой единицы
     * @param  int  $extraUnitNumerator  числитель доли каждой единицы сверх первой
     * @param  int  $extraUnitDenominator  знаменатель той же доли
     * @param  array<int, ImagePriceStepData>  $steps  ступени числа единиц по площади результата
     * @param  array<int, ImagePriceMultiplierData>  $multipliers  множители по значению параметра
     * @param  array<int, ImagePriceMatrixEntryData>  $matrix  число единиц по сочетанию значений параметров
     * @param  bool  $countsInput  тарифицируется ли площадь исходного изображения
     * @param  int  $promptTokenUnitsPerMillion  надбавка за токены промпта: единиц на миллион токенов
     * @param  array<string, array<int, string>>  $values  значения параметров, цену которых приложение знает
     */
    public function __construct(
        public ImagePriceFormula $formula,
        public string $expectedUnit,
        public int $expectedUnitPrice,
        public bool $roundsAreaUp = false,
        public int $extraUnitNumerator = 1,
        public int $extraUnitDenominator = 1,
        #[DataCollectionOf(ImagePriceStepData::class)]
        public array $steps = [],
        #[DataCollectionOf(ImagePriceMultiplierData::class)]
        public array $multipliers = [],
        #[DataCollectionOf(ImagePriceMatrixEntryData::class)]
        public array $matrix = [],
        public bool $countsInput = false,
        public int $promptTokenUnitsPerMillion = 0,
        public array $values = [],
    ) {}

    /**
     * Число единиц изображения такой площади по ступеням, в тысячных долях
     * единицы. Результат крупнее всех ступеней считается по самой дорогой
     * из них, чтобы не занизить счёт.
     */
    public function unitsForArea(int $pixels): int
    {
        foreach ($this->steps as $step) {
            if ($step->covers($pixels)) {
                return $step->units;
            }
        }

        return $this->highestStepUnits();
    }

    /**
     * Число единиц изображения по таблице в тысячных долях единицы или `null`,
     * если сочетание значений в таблице не описано: цену такого сочетания
     * приложение объявить не может.
     *
     * @param  array<string, string>  $values  выбранные значения параметров
     */
    public function unitsForValues(array $values): ?int
    {
        foreach ($this->matrix as $entry) {
            if ($entry->matches($values)) {
                return $entry->units;
            }
        }

        return null;
    }

    /**
     * Наибольшее число единиц среди ступеней.
     */
    private function highestStepUnits(): int
    {
        $units = 0;

        foreach ($this->steps as $step) {
            $units = max($units, $step->units);
        }

        return $units;
    }
}

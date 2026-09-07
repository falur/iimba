<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Data\Image\ImageModelParameterData;
use App\Data\Image\ImageSizeLimitsData;
use App\Enums\ImageGenerationMode;
use App\Enums\MediaSourceImageField;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Present;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Описание одной модели изображений у провайдера: режим работы, параметры
 * генерации с допустимыми значениями, предел числа изображений, форма поля
 * исходного изображения, цена за единицу тарификации и ограничения размера
 * результата, если модель их объявляет. Формулы количества единиц здесь нет: её провайдер публикует только текстом, и она приходит
 * из настройки приложения.
 */
final class ImageModelDescriptionData extends Data
{
    /**
     * @param  array<int, ImageModelParameterData>  $parameters  параметры генерации с допустимыми значениями
     * @param  string  $billingUnit  название единицы тарификации у провайдера
     * @param  int  $unitPrice  цена провайдера за единицу в тысячных долях копейки
     */
    public function __construct(
        #[Required, StringType]
        public string $modelCode,
        #[Required, StringType]
        public string $name,
        #[Present, Nullable, StringType]
        public ?string $description,
        #[Required]
        public ImageGenerationMode $mode,
        #[Required, IntegerType, Min(1)]
        public int $maxImages,
        #[Required, ArrayType]
        #[DataCollectionOf(ImageModelParameterData::class)]
        public array $parameters,
        #[Required, BooleanType]
        public bool $isDeprecated,
        #[Required, StringType]
        public string $billingUnit,
        #[Required, IntegerType, Min(0)]
        public int $unitPrice,
        public ?MediaSourceImageField $sourceImageField = null,
        public ?ImageSizeLimitsData $sizeLimits = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'modelCode' => 'код модели',
            'name' => 'название модели',
            'description' => 'описание модели',
            'mode' => 'режим работы модели',
            'maxImages' => 'максимум изображений за генерацию',
            'parameters' => 'параметры генерации',
            'isDeprecated' => 'признак устаревшей модели',
            'billingUnit' => 'единица тарификации',
            'unitPrice' => 'цена за единицу',
            'sourceImageField' => 'поле исходного изображения',
            'sizeLimits' => 'ограничения размера результата',
        ];
    }
}

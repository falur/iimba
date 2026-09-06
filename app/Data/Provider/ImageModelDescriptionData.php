<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Data\Image\ImageModelParameterData;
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
 * генерации с допустимыми значениями, предел числа изображений и форма поля
 * исходного изображения. Цены здесь нет: провайдер публикует формулу только
 * текстом, а правило расчёта приходит из настройки приложения.
 */
final class ImageModelDescriptionData extends Data
{
    /**
     * @param  array<int, ImageModelParameterData>  $parameters  параметры генерации с допустимыми значениями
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
        public ?MediaSourceImageField $sourceImageField = null,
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
            'sourceImageField' => 'поле исходного изображения',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Data\Image;

use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\WithoutValidation;
use Spatie\LaravelData\Data;

/**
 * Ввод пользователя для запуска генерации: модель, промпт, выбранные значения
 * параметров и количество изображений. Исходным изображением режима изменения
 * бывает либо загруженный файл, либо результат собственной готовой генерации.
 */
final class ImageGenerationRequestData extends Data
{
    /** Наибольший размер загружаемого исходного изображения, килобайт. */
    public const int MAX_SOURCE_FILE_KILOBYTES = 20480;

    /**
     * @param  array<int, ImageGenerationParameterData>  $parameters  выбранные значения параметров
     */
    public function __construct(
        #[Required, IntegerType]
        public int $imageModelId,
        #[Required, StringType, Max(4000)]
        public string $prompt,
        #[ArrayType]
        #[DataCollectionOf(ImageGenerationParameterData::class)]
        public array $parameters = [],
        #[IntegerType, Min(1), Max(4)]
        public int $imagesCount = 1,
        #[WithoutValidation]
        public ?UploadedFile $sourceFile = null,
        #[Nullable, IntegerType]
        public ?int $sourceGenerationId = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'imageModelId' => 'модель',
            'prompt' => 'промпт',
            'parameters' => 'параметры генерации',
            'imagesCount' => 'количество изображений',
            'sourceFile' => 'исходное изображение',
            'sourceGenerationId' => 'исходная генерация',
        ];
    }
}

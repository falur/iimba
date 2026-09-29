<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Data\Image\ImageGenerationParameterData;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Запрос примерной цены: те же поля формы, что и у запуска, кроме исходного
 * изображения. Промпт необязателен — цену редактор показывает и до того,
 * как пользователь его напишет, — но у моделей с тарификацией по токенам
 * его длина на цену влияет.
 */
final class ImageGenerationEstimateRequestData extends Data
{
    /**
     * @param  array<int, ImageGenerationParameterData>  $parameters  выбранные значения параметров
     */
    public function __construct(
        #[Required, IntegerType]
        public int $imageModelId,
        // Промпт необязателен и приходит пустым, пока пользователь его не написал:
        // цену редактор показывает сразу. Без `Nullable` правило `required`
        // отвергло бы пустую строку, и цена не появилась бы вовсе.
        #[Nullable, StringType, Max(4000)]
        public ?string $prompt = null,
        #[ArrayType]
        #[DataCollectionOf(ImageGenerationParameterData::class)]
        public array $parameters = [],
        #[IntegerType, Min(1), Max(4)]
        public int $imagesCount = 1,
        #[IntegerType, Min(0), Max(1000000000)]
        public int $inputPixels = 0,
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
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Data\Image;

use App\Enums\ImageGenerationMode;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Модель в выборе пользователя: название, описание, режим, параметры
 * с допустимыми значениями и примерная цена одной генерации при значениях
 * по умолчанию. Код модели, себестоимость провайдера и размер наценки
 * пользователю не показываются.
 */
final class ImageModelOptionData extends Data
{
    /**
     * @param  array<int, ImageModelParameterData>  $parameters  параметры генерации с допустимыми значениями
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public ImageGenerationMode $mode,
        public int $maxImages,
        #[DataCollectionOf(ImageModelParameterData::class)]
        public array $parameters,
        public int $estimatedPrice,
    ) {}
}

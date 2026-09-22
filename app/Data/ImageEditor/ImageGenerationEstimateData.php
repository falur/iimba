<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Data\Image\ImageSizeData;
use Spatie\LaravelData\Data;

/**
 * Примерная цена генерации и фактические стороны её результата. Пустая цена
 * означает модель, объявить цену которой нельзя: её редактор в выбор
 * не предлагает.
 */
final class ImageGenerationEstimateData extends Data
{
    public function __construct(
        public ?int $estimatedPrice,
        public ?ImageSizeData $resultSize,
    ) {}
}

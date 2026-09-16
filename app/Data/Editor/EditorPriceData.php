<?php

declare(strict_types=1);

namespace App\Data\Editor;

use App\Data\Image\ImageSizeData;
use Spatie\LaravelData\Data;

/**
 * Примерная цена генерации и фактические стороны результата — размер,
 * вписанный в ограничения модели. Цена объявляется именно за него.
 */
final class EditorPriceData extends Data
{
    public function __construct(
        public ?int $estimatedPrice,
        public ?ImageSizeData $resultSize,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Enums\MediaGenerationStatus;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Генерация изображения так, как её видит редактор: чем она была, чем
 * закончилась и что можно положить на холст. Себестоимость провайдера,
 * наценка и удержание сюда не попадают — редактор о деньгах знает
 * только объявленную цену до запуска.
 */
final class ImageGenerationViewData extends Data
{
    /**
     * @param  array<int, ImageGenerationImageData>  $images  изображения результата
     */
    public function __construct(
        public int $id,
        public MediaGenerationStatus $status,
        public string $statusLabel,
        public string $prompt,
        public string $modelName,
        public ?CarbonImmutable $createdAt,
        public ?string $failureMessage,
        #[DataCollectionOf(ImageGenerationImageData::class)]
        public array $images,
    ) {}
}

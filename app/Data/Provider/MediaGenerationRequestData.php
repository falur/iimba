<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Data\Image\ImageGenerationParameterData;
use App\Enums\MediaSourceImageField;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Запрос генерации к провайдеру. Содержит только то, что уходит наружу:
 * код модели, промпт, значения параметров и содержимое исходного файла.
 * Идентификаторов пользователя, генерации и чата, адреса почты, сведений
 * о балансе и имён файлов в запросе нет.
 */
final class MediaGenerationRequestData extends Data
{
    /**
     * @param  array<int, ImageGenerationParameterData>  $parameters  выбранные значения параметров
     */
    public function __construct(
        public string $modelCode,
        public string $prompt,
        #[DataCollectionOf(ImageGenerationParameterData::class)]
        public array $parameters,
        public int $imagesCount,
        public ?MediaSourceImageData $sourceImage = null,
        public ?MediaSourceImageField $sourceImageField = null,
    ) {}
}

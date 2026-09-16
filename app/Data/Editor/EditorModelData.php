<?php

declare(strict_types=1);

namespace App\Data\Editor;

use App\Data\Image\ImageModelOptionData;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Модель в форме редактора: то же, что видит раздел изображений, с параметрами
 * в форме, удобной браузеру. Себестоимость провайдера и наценка наружу не уходят.
 */
final class EditorModelData extends Data
{
    /**
     * @param  array<int, EditorModelParameterData>  $parameters  параметры модели
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public int $maxImages,
        #[DataCollectionOf(EditorModelParameterData::class)]
        public array $parameters,
        public int $estimatedPrice,
    ) {}

    public static function fromOption(ImageModelOptionData $option): self
    {
        return new self(
            id: $option->id,
            name: $option->name,
            description: $option->description,
            maxImages: $option->maxImages,
            parameters: array_map(
                callback: static fn ($parameter): EditorModelParameterData => EditorModelParameterData::fromParameter($parameter),
                array: $option->parameters,
            ),
            estimatedPrice: $option->estimatedPrice,
        );
    }
}

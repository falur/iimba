<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Data\Image\ImageModelOptionData;
use App\Enums\ImageGenerationMode;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Модель генерации в форме редактора. От выбора в разделе изображений
 * отличается только подписями параметров: редактор собирает форму сам
 * и переводить имена параметров не должен.
 */
final class ImageEditorModelData extends Data
{
    /**
     * @param  array<int, ImageEditorParameterData>  $parameters  параметры с подписями и значениями
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public ImageGenerationMode $mode,
        public int $maxImages,
        #[DataCollectionOf(ImageEditorParameterData::class)]
        public array $parameters,
        public int $estimatedPrice,
    ) {}

    public static function fromOption(ImageModelOptionData $option): self
    {
        return new self(
            id: $option->id,
            name: $option->name,
            description: $option->description,
            mode: $option->mode,
            maxImages: $option->maxImages,
            parameters: array_map(
                static fn ($parameter): ImageEditorParameterData => ImageEditorParameterData::fromModelParameter($parameter),
                $option->parameters,
            ),
            estimatedPrice: $option->estimatedPrice,
        );
    }
}

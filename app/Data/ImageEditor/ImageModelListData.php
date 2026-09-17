<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Модели выбранного режима, доступные редактору для новой генерации.
 */
final class ImageModelListData extends Data
{
    /**
     * @param  array<int, ImageEditorModelData>  $models  модели с параметрами и примерной ценой
     */
    public function __construct(
        #[DataCollectionOf(ImageEditorModelData::class)]
        public array $models,
    ) {}
}

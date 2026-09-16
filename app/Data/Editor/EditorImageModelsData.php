<?php

declare(strict_types=1);

namespace App\Data\Editor;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Доступные модели режима с параметрами и примерной ценой при значениях
 * по умолчанию. Состав тот же, что видит раздел изображений.
 */
final class EditorImageModelsData extends Data
{
    /**
     * @param  array<int, EditorModelData>  $models  доступные модели режима
     */
    public function __construct(
        #[DataCollectionOf(EditorModelData::class)]
        public array $models,
    ) {}
}

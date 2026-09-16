<?php

declare(strict_types=1);

namespace App\Http\Controllers\Editor;

use App\Actions\Image\ListAvailableImageModels;
use App\Data\Editor\EditorImageModelsData;
use App\Data\Editor\EditorImageModelsRequestData;
use App\Data\Editor\EditorModelData;
use App\Data\Image\ImageModelOptionData;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Доступные модели режима с параметрами и примерной ценой при значениях
 * по умолчанию. Перечень тот же, что видит раздел изображений.
 */
final class ListImageModelsController extends Controller
{
    public function __construct(
        private readonly ListAvailableImageModels $listAvailableImageModels,
    ) {}

    public function __invoke(Request $request): EditorImageModelsData
    {
        $input = EditorImageModelsRequestData::validateAndCreate($request->query());

        return new EditorImageModelsData(
            models: array_map(
                callback: static fn (ImageModelOptionData $option): EditorModelData => EditorModelData::fromOption($option),
                array: $this->listAvailableImageModels->handle($input->mode),
            ),
        );
    }
}

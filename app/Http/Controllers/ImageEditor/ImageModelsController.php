<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\ListAvailableImageModels;
use App\Data\Image\ImageModelOptionData;
use App\Data\ImageEditor\ImageEditorModelData;
use App\Data\ImageEditor\ImageModelListData;
use App\Data\ImageEditor\ImageModelsRequestData;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Модели выбранного режима, доступные редактору для новой генерации. Перечень
 * тот же, что видит раздел изображений: собственного отбора контур не заводит.
 */
final class ImageModelsController extends Controller
{
    public function __invoke(Request $request, ListAvailableImageModels $listAvailableImageModels): ImageModelListData
    {
        $input = ImageModelsRequestData::validateAndCreate($request);

        return new ImageModelListData(array_map(
            static fn (ImageModelOptionData $option): ImageEditorModelData => ImageEditorModelData::fromOption($option),
            $listAvailableImageModels->handle($input->mode),
        ));
    }
}

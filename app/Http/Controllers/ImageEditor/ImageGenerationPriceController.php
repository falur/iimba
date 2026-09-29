<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\EstimateImageGenerationPrice;
use App\Data\ImageEditor\ImageGenerationEstimateData;
use App\Data\ImageEditor\ImageGenerationEstimateRequestData;
use App\Http\Controllers\Controller;
use App\Models\ImageModel;
use App\Support\ImageSizeCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Примерная цена генерации при выбранных параметрах и фактические стороны
 * её результата. Считает тот же Action, что и раздел изображений, поэтому
 * объявленная редактором цена совпадает с удержанием при запуске.
 */
final class ImageGenerationPriceController extends Controller
{
    /**
     * Ответ собирается явно: запрос цены ничего не создаёт, а Data-объект,
     * отданный из контроллера сам, ответил бы на POST кодом 201.
     */
    public function __invoke(Request $request, EstimateImageGenerationPrice $estimateImageGenerationPrice): JsonResponse
    {
        $input = ImageGenerationEstimateRequestData::validateAndCreate($request);

        $imageModel = ImageModel::query()->find($input->imageModelId);

        if (! $imageModel instanceof ImageModel || ! $imageModel->isAvailableForNewRequests()) {
            abort(404);
        }

        $parameters = $imageModel->allowedParameters($input->parameters);

        return new JsonResponse(new ImageGenerationEstimateData(
            estimatedPrice: $estimateImageGenerationPrice->handle(
                imageModel: $imageModel,
                parameters: $parameters,
                imagesCount: $input->imagesCount,
                prompt: $input->prompt ?? '',
                inputPixels: $input->inputPixels,
            ),
            resultSize: ImageSizeCalculator::resolve(parameters: $parameters, limits: $imageModel->size_limits),
        ));
    }
}

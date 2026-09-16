<?php

declare(strict_types=1);

namespace App\Http\Controllers\Editor;

use App\Actions\Image\EstimateImageGenerationPrice;
use App\Data\Editor\EditorPriceData;
use App\Data\Image\ImageGenerationRequestData;
use App\Http\Controllers\Controller;
use App\Models\ImageModel;
use App\Support\ImageSizeCalculator;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Примерная цена генерации и фактические стороны результата. Собственных правил
 * контур не заводит: и цена, и вписывание размера приходят из домена изображений.
 */
final class EstimateImageGenerationPriceController extends Controller
{
    public function __construct(
        private readonly EstimateImageGenerationPrice $estimateImageGenerationPrice,
        private readonly ResponseFactory $responses,
    ) {}

    /**
     * Оценка ничего не создаёт, поэтому отвечает 200, а не 201.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $input = ImageGenerationRequestData::validateAndCreate($request->all());
        $imageModel = ImageModel::query()->find($input->imageModelId);

        if (! $imageModel instanceof ImageModel || ! $imageModel->isAvailableForNewRequests()) {
            return $this->responses->json(
                new EditorPriceData(estimatedPrice: null, resultSize: null),
            );
        }

        $price = new EditorPriceData(
            estimatedPrice: $this->estimateImageGenerationPrice->handle(
                imageModel: $imageModel,
                parameters: $input->parameters,
                imagesCount: $input->imagesCount,
                prompt: $input->prompt,
            ),
            resultSize: ImageSizeCalculator::resolve(
                parameters: $input->parameters,
                limits: $imageModel->size_limits,
            ),
        );

        return $this->responses->json($price);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\StartImageGeneration;
use App\Data\Image\ImageGenerationRequestData;
use App\Data\ImageEditor\ImageGenerationStartResponseData;
use App\Http\Controllers\Controller;
use App\Models\ImageModel;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Запуск генерации из редактора. Собственных правил запуск не заводит: удержание,
 * предел одновременных генераций, вписывание размера в ограничения модели
 * и списание по факту делает тот же Action, что и в разделе изображений,
 * и отказ приходит той же причиной с её мерой.
 */
final class ImageGenerationStartController extends Controller
{
    /**
     * Принятый запуск создал генерацию и отвечает 201, отказ не создал ничего
     * и отвечает 200: отказ — это ответ контура, а не ошибка запроса.
     */
    public function __invoke(
        Request $request,
        Guard $guard,
        StartImageGeneration $startImageGeneration,
    ): JsonResponse {
        $request->validate([
            'sourceFile' => 'nullable|image|mimes:jpeg,png,webp|max:20480',
        ]);
        $input = ImageGenerationRequestData::validateAndCreate($request);

        $imageModel = ImageModel::query()->find($input->imageModelId);

        if ($imageModel instanceof ImageModel && ! $imageModel->allowsImagesCount($input->imagesCount)) {
            throw ValidationException::withMessages([
                'imagesCount' => sprintf('Эта модель отдаёт не больше %d изображений за генерацию.', $imageModel->max_images),
            ]);
        }

        $result = $startImageGeneration->handle(
            user: $this->account($guard),
            request: new ImageGenerationRequestData(
                imageModelId: $input->imageModelId,
                prompt: $input->prompt,
                parameters: $imageModel instanceof ImageModel ? $imageModel->allowedParameters($input->parameters) : [],
                imagesCount: $input->imagesCount,
                sourceGenerationId: $input->sourceGenerationId,
                sourceFile: $input->sourceFile,
            ),
        );

        return new JsonResponse(
            data: ImageGenerationStartResponseData::fromStartResult($result),
            status: $result->isStarted ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }
}

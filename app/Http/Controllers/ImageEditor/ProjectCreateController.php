<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\CreateImageEditorProject;
use App\Data\ImageEditor\ImageEditorProjectCreateRequestData;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Заведение проекта с именем и документом сцены. Тремя путями появления
 * проекта — кнопкой «Новый», приходом из истории изображений и первым
 * изменением пустого холста — распоряжается редактор, а контур принимает
 * их одинаково и отвечает заведённой строкой списка.
 */
final class ProjectCreateController extends Controller
{
    public function __invoke(
        Request $request,
        Guard $guard,
        CreateImageEditorProject $createImageEditorProject,
    ): JsonResponse {
        $input = ImageEditorProjectCreateRequestData::validateAndCreate($request);

        $project = $createImageEditorProject->handle(
            user: $this->account($guard),
            name: $input->name,
            document: $input->document,
        );

        return new JsonResponse(data: $project, status: Response::HTTP_CREATED);
    }
}

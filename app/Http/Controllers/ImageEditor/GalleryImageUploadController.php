<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\UploadGalleryImage;
use App\Data\ImageEditor\GalleryImageUploadRequestData;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Загрузка картинки в галерею обратившегося. Уменьшение крупного файла дольше
 * обычного запроса, поэтому маршрут поднимает себе предел времени выполнения
 * до таймаута веб-сервера: наружу это ничего не меняет — ответ приходит
 * с уже готовой картинкой.
 */
final class GalleryImageUploadController extends Controller
{
    /** Предел времени выполнения запроса загрузки, секунды. Столько же ждёт веб-сервер. */
    private const int EXECUTION_TIME_LIMIT_SECONDS = 300;

    /**
     * Принятая загрузка создала картинку и отвечает 201, отказ по исчерпанному
     * пределу не создал ничего и отвечает 200: отказ — это ответ контура,
     * а не ошибка запроса.
     */
    public function __invoke(
        Request $request,
        Guard $guard,
        UploadGalleryImage $uploadGalleryImage,
    ): JsonResponse {
        $input = GalleryImageUploadRequestData::validateAndCreate($request);

        set_time_limit(self::EXECUTION_TIME_LIMIT_SECONDS);

        $result = $uploadGalleryImage->handle(user: $this->account($guard), file: $input->file);

        return new JsonResponse(
            data: $result,
            status: $result->isUploaded ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }
}

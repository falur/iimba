<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\ImportStockImage;
use App\Data\ImageEditor\StockImageImportRequestData;
use App\Http\Controllers\Controller;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Добавление картинки стока в галерею обратившегося. Отвечает той же формой,
 * что и загрузка файла: добавленная картинка приходит с 201, отказ —
 * исчерпанный предел галереи, исчезнувшая у источника картинка,
 * его недоступность — успешным ответом с причиной словами.
 *
 * Скачивание и уменьшение идут прямо в запросе: ответ обязан принести
 * готовую картинку — её тут же кладут на холст, — поэтому маршрут поднимает
 * себе предел времени выполнения до таймаута веб-сервера.
 */
final class StockImageImportController extends Controller
{
    public function __invoke(
        Request $request,
        Guard $guard,
        Config $config,
        ImportStockImage $importStockImage,
    ): JsonResponse {
        $input = StockImageImportRequestData::validateAndCreate($request);

        set_time_limit($config->integer('pixabay.request_time_limit'));

        $result = $importStockImage->handle(user: $this->account($guard), imageId: $input->imageId);

        return new JsonResponse(
            data: $result,
            status: $result->isUploaded ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }
}

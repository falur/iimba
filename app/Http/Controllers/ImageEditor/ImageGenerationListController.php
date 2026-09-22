<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\ListUserImageGenerations;
use App\Data\ImageEditor\ImageGenerationPageData;
use App\Data\ImageEditor\ImageGenerationPageRequestData;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;

/**
 * Страница готовых генераций обратившегося: из неё редактор берёт изображения
 * на холст. Чужие генерации в списке не появляются.
 */
final class ImageGenerationListController extends Controller
{
    public function __invoke(
        Request $request,
        Guard $guard,
        ListUserImageGenerations $listUserImageGenerations,
    ): ImageGenerationPageData {
        $input = ImageGenerationPageRequestData::validateAndCreate($request);

        return $listUserImageGenerations->handle(user: $this->account($guard), cursor: $input->cursor);
    }
}

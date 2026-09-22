<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\ListUserGalleryImages;
use App\Data\ImageEditor\GalleryImagePageData;
use App\Data\ImageEditor\GalleryImagePageRequestData;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;

/**
 * Страница галереи обратившегося: из неё вкладка «Файл» берёт картинки
 * на холст. Чужие картинки в списке не появляются.
 */
final class GalleryImageListController extends Controller
{
    public function __invoke(
        Request $request,
        Guard $guard,
        ListUserGalleryImages $listUserGalleryImages,
    ): GalleryImagePageData {
        $input = GalleryImagePageRequestData::validateAndCreate($request);

        return $listUserGalleryImages->handle(user: $this->account($guard), cursor: $input->cursor);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\ListUserImageEditorProjects;
use App\Data\ImageEditor\ImageEditorProjectPageData;
use App\Data\ImageEditor\ImageEditorProjectPageRequestData;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;

/**
 * Страница проектов обратившегося, свежие по дате изменения сверху: из неё
 * вкладка «Проекты» показывает список и берёт работу, которая открывается
 * при входе в редактор. Чужие проекты в списке не появляются.
 */
final class ProjectListController extends Controller
{
    public function __invoke(
        Request $request,
        Guard $guard,
        ListUserImageEditorProjects $listUserImageEditorProjects,
    ): ImageEditorProjectPageData {
        $input = ImageEditorProjectPageRequestData::validateAndCreate($request);

        return $listUserImageEditorProjects->handle(user: $this->account($guard), cursor: $input->cursor);
    }
}

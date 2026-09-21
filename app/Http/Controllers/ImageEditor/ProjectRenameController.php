<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\RenameImageEditorProject;
use App\Data\ImageEditor\ImageEditorProjectData;
use App\Data\ImageEditor\ImageEditorProjectRenameRequestData;
use App\Http\Controllers\Controller;
use App\Models\ImageEditorProject;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Переименование проекта. Пустое имя не принимается: отсекает его правило DTO,
 * и отказ приходит 422 наравне с прочим неверным вводом.
 */
final class ProjectRenameController extends Controller
{
    public function __invoke(
        ImageEditorProject $project,
        Request $request,
        Guard $guard,
        RenameImageEditorProject $renameImageEditorProject,
    ): ImageEditorProjectData {
        if (! $project->belongsToUser($this->account($guard))) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $input = ImageEditorProjectRenameRequestData::validateAndCreate($request);

        return $renameImageEditorProject->handle(project: $project, name: $input->name);
    }
}

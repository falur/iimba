<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\SaveImageEditorProjectDocument;
use App\Data\ImageEditor\ImageEditorProjectDocumentRequestData;
use App\Data\ImageEditor\ImageEditorProjectSavedData;
use App\Http\Controllers\Controller;
use App\Models\ImageEditorProject;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Сохранение документа сцены. Сюда приходит отложенная отправка редактора
 * после завершённых действий, поэтому ответ несёт новую дату изменения:
 * по ней вкладка обновляет строку текущего проекта, не перечитывая список.
 */
final class ProjectSaveController extends Controller
{
    public function __invoke(
        ImageEditorProject $project,
        Request $request,
        Guard $guard,
        SaveImageEditorProjectDocument $saveImageEditorProjectDocument,
    ): ImageEditorProjectSavedData {
        if (! $project->belongsToUser($this->account($guard))) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $input = ImageEditorProjectDocumentRequestData::validateAndCreate($request);

        return $saveImageEditorProjectDocument->handle(project: $project, document: $input->document);
    }
}

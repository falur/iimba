<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\DeleteImageEditorProject;
use App\Http\Controllers\Controller;
use App\Models\ImageEditorProject;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Response;

/**
 * Удаление проекта. Что открыть на месте удалённого, решает редактор:
 * следующий по свежести, а когда проектов не осталось — пустой холст.
 */
final class ProjectDeleteController extends Controller
{
    public function __invoke(
        ImageEditorProject $project,
        Guard $guard,
        DeleteImageEditorProject $deleteImageEditorProject,
    ): Response {
        if (! $project->belongsToUser($this->account($guard))) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $deleteImageEditorProject->handle($project);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}

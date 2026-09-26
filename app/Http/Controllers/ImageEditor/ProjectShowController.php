<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\DescribeImageEditorProject;
use App\Data\ImageEditor\ImageEditorProjectViewData;
use App\Http\Controllers\Controller;
use App\Models\ImageEditorProject;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Response;

/**
 * Чтение проекта: имя, документ сцены и дата изменения. Чужой проект отвечает
 * 404 наравне с несуществующим — иначе по ответу было бы видно, что такая
 * работа у кого-то есть.
 */
final class ProjectShowController extends Controller
{
    public function __invoke(
        ImageEditorProject $project,
        Guard $guard,
        DescribeImageEditorProject $describeImageEditorProject,
    ): ImageEditorProjectViewData {
        if (! $project->belongsToUser($this->account($guard))) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return $describeImageEditorProject->handle($project);
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\ImageEditorProjectData;
use App\Models\ImageEditorProject;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Переименовать проект. Имя — единственное, что о работе видно в списке,
 * поэтому пустым оно не бывает; отсекает пустое имя правило DTO.
 *
 * Чей это проект, решает точка входа.
 */
final class RenameImageEditorProject
{
    use AsAction;

    public function handle(ImageEditorProject $project, string $name): ImageEditorProjectData
    {
        $project->name = $name;
        $project->save();

        return new ImageEditorProjectData(
            id: $project->id,
            name: $project->name,
            updatedAt: $project->updated_at,
        );
    }
}

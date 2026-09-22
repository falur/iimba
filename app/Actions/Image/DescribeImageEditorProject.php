<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\ImageEditorProjectViewData;
use App\Models\ImageEditorProject;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Открываемый проект целиком: имя, документ сцены и дата изменения. Документ
 * уходит строкой как есть — приложение в его устройство не заглядывает.
 *
 * Чей это проект, решает точка входа.
 */
final class DescribeImageEditorProject
{
    use AsAction;

    public function handle(ImageEditorProject $project): ImageEditorProjectViewData
    {
        return new ImageEditorProjectViewData(
            id: $project->id,
            name: $project->name,
            document: $project->document,
            updatedAt: $project->updated_at,
        );
    }
}

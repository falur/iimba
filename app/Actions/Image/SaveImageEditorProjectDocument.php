<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\ImageEditorProjectSavedData;
use App\Models\ImageEditorProject;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Сохранить документ сцены в проекте. Сохранение — снимок целиком: история
 * редактора устроена снимками документа, и пошагового слияния сцен у неё нет.
 * Поэтому одновременная правка одного проекта в двух вкладках разрешается
 * правилом «побеждает последняя отправка».
 *
 * Чей это проект, решает точка входа.
 */
final class SaveImageEditorProjectDocument
{
    use AsAction;

    public function handle(ImageEditorProject $project, string $document): ImageEditorProjectSavedData
    {
        $project->document = $document;
        $project->save();

        return new ImageEditorProjectSavedData(updatedAt: $project->updated_at);
    }
}

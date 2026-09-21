<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Models\ImageEditorProject;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Удалить проект пользователя. Удаление окончательно: истории версий
 * у проекта нет, и хранить запись без документа незачем. Картинки,
 * на которые ссылалась сцена, остаются в галерее и в истории генераций —
 * проект держал только их адреса.
 *
 * Чей это проект, решает точка входа.
 */
final class DeleteImageEditorProject
{
    use AsAction;

    public function handle(ImageEditorProject $project): void
    {
        $project->delete();
    }
}

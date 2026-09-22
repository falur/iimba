<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\ImageEditorProjectData;
use App\Data\ImageEditor\ImageEditorProjectPageData;
use App\Models\ImageEditorProject;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Страница проектов пользователя для вкладки «Проекты», свежие по дате
 * изменения сверху. Первая строка первой страницы — та работа, которую
 * редактор открывает при входе.
 *
 * Документ сцены в запрос не попадает: страница из сотни сцен весила бы
 * мегабайты, а вкладке нужны только имя и дата изменения. Порядок дополнен
 * идентификатором — курсорной постраничности нужен однозначный порядок,
 * а две работы успевают сохраниться в одну и ту же секунду.
 */
final class ListUserImageEditorProjects
{
    use AsAction;

    /** Сколько проектов отдаётся одной страницей. */
    public const int PER_PAGE = 20;

    public function handle(User $user, ?string $cursor = null): ImageEditorProjectPageData
    {
        $page = ImageEditorProject::query()
            ->select(['id', 'user_id', 'name', 'updated_at'])
            ->where(column: 'user_id', operator: '=', value: $user->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->cursorPaginate(perPage: self::PER_PAGE, cursor: $cursor);

        $projects = [];

        foreach ($page->items() as $project) {
            $projects[] = new ImageEditorProjectData(
                id: $project->id,
                name: $project->name,
                updatedAt: $project->updated_at,
            );
        }

        return new ImageEditorProjectPageData(
            projects: $projects,
            nextCursor: $page->nextCursor()?->encode(),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\ImageEditorProjectData;
use App\Models\ImageEditorProject;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Завести проект пользователя с готовым документом сцены. Тремя путями
 * появления проекта — кнопкой «Новый», приходом из истории изображений
 * и первым изменением пустого холста — распоряжается редактор; сюда
 * все три приходят одинаково.
 */
final class CreateImageEditorProject
{
    use AsAction;

    public function handle(User $user, string $name, string $document): ImageEditorProjectData
    {
        $project = new ImageEditorProject;
        $project->user()->associate($user);
        $project->name = $name;
        $project->document = $document;
        $project->save();

        return new ImageEditorProjectData(
            id: $project->id,
            name: $project->name,
            updatedAt: $project->updated_at,
        );
    }
}

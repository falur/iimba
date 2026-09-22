<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Страница проектов пользователя, свежие по дате изменения сверху.
 * Постраничность курсорная: список пересобирается на каждое сохранение,
 * и номер страницы сдвигал бы уже показанное. Пустой курсор следующей
 * страницы означает конец списка.
 */
final class ImageEditorProjectPageData extends Data
{
    /**
     * @param  array<int, ImageEditorProjectData>  $projects  проекты, свежие сверху
     */
    public function __construct(
        #[DataCollectionOf(ImageEditorProjectData::class)]
        public array $projects,
        public ?string $nextCursor,
    ) {}
}

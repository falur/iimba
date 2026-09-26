<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Models\ImageEditorProject;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Новое имя проекта. Пустое имя не принимается: строка списка без имени
 * не отличима от соседних, и вернуться к такому проекту пользователь
 * не сможет.
 */
final class ImageEditorProjectRenameRequestData extends Data
{
    public function __construct(
        #[Required, StringType, Max(ImageEditorProject::MAX_NAME_LENGTH)]
        public string $name,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => 'имя проекта',
        ];
    }
}

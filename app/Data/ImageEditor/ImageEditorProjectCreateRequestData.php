<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Models\ImageEditorProject;
use Closure;
use Spatie\LaravelData\Attributes\MergeValidationRules;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Заводимый проект: имя из модалки либо автоимя прихода из истории изображений
 * и документ сцены, с которым редактор работает прямо сейчас. Правила те же,
 * что у переименования и у сохранения документа: свод у проекта один.
 */
#[MergeValidationRules]
final class ImageEditorProjectCreateRequestData extends Data
{
    public function __construct(
        #[Required, StringType, Max(ImageEditorProject::MAX_NAME_LENGTH)]
        public string $name,
        #[Required, StringType]
        public string $document,
    ) {}

    /**
     * @return array<string, array<int, Closure>>
     */
    public static function rules(): array
    {
        return [
            'document' => [
                ImageEditorProjectDocumentRequestData::documentSizeRule(),
                ImageEditorProjectDocumentRequestData::documentJsonRule(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => 'имя проекта',
            'document' => 'документ сцены',
        ];
    }
}

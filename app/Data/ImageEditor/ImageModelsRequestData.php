<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Enums\ImageGenerationMode;
use Spatie\LaravelData\Attributes\Validation\Enum;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

/**
 * Запрос перечня моделей: режим, для которого редактор собирает форму.
 */
final class ImageModelsRequestData extends Data
{
    public function __construct(
        #[Required, Enum(ImageGenerationMode::class)]
        public ImageGenerationMode $mode,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'mode' => 'режим генерации',
        ];
    }
}

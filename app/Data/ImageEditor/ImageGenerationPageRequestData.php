<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Запрос страницы готовых генераций: курсор, полученный с предыдущей страницей.
 * Пустой курсор читает первую страницу.
 */
final class ImageGenerationPageRequestData extends Data
{
    public function __construct(
        #[Nullable, StringType, Max(255)]
        public ?string $cursor = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'cursor' => 'курсор постраничности',
        ];
    }
}

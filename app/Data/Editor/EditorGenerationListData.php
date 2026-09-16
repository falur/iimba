<?php

declare(strict_types=1);

namespace App\Data\Editor;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Страница перечня генераций и курсор следующей страницы. Пустой курсор
 * означает, что страниц больше нет.
 */
final class EditorGenerationListData extends Data
{
    /**
     * @param  array<int, EditorGenerationData>  $generations  генерации страницы
     */
    public function __construct(
        #[DataCollectionOf(EditorGenerationData::class)]
        public array $generations,
        public ?string $nextCursor,
    ) {}
}

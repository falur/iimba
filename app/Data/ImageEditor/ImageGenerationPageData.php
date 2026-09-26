<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Страница готовых генераций пользователя. Постраничность курсорная:
 * список растёт сверху новыми генерациями, и номер страницы сдвигал бы
 * уже показанное. Пустой курсор следующей страницы означает конец списка.
 */
final class ImageGenerationPageData extends Data
{
    /**
     * @param  array<int, ImageGenerationViewData>  $generations  готовые генерации, свежие сверху
     */
    public function __construct(
        #[DataCollectionOf(ImageGenerationViewData::class)]
        public array $generations,
        public ?string $nextCursor,
    ) {}
}

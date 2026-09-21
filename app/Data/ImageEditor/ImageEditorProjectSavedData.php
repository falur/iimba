<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * Итог сохранения документа: новая дата изменения проекта. По ней вкладка
 * обновляет строку текущего проекта в списке, не перечитывая страницу.
 */
final class ImageEditorProjectSavedData extends Data
{
    public function __construct(
        public ?CarbonImmutable $updatedAt,
    ) {}
}

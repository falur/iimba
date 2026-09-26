<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * Строка проекта в списке вкладки «Проекты»: имя и дата изменения. Документ
 * сцены в строку не входит — список из сотни сцен весил бы мегабайты
 * на каждое открытие вкладки.
 */
final class ImageEditorProjectData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?CarbonImmutable $updatedAt,
    ) {}
}

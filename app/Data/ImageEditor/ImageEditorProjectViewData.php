<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * Открываемый проект: имя, документ сцены и дата изменения. Документ уходит
 * строкой JSON как есть — разбирает его только пакет редактора, приложение
 * в его устройство не заглядывает.
 */
final class ImageEditorProjectViewData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $document,
        public ?CarbonImmutable $updatedAt,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Data\Image\ImageGenerationStartResultData;
use App\Enums\MediaGenerationRefusalReason;
use Spatie\LaravelData\Data;

/**
 * Итог запуска генерации из редактора: принятый запуск с идентификатором
 * генерации либо отказ с причиной, её мерой и готовой формулировкой.
 * Формулировку даёт сам итог запуска, поэтому редактор и раздел изображений
 * объясняют отказ одними и теми же словами.
 */
final class ImageGenerationStartResponseData extends Data
{
    public function __construct(
        public bool $isStarted,
        public ?int $generationId,
        public ?MediaGenerationRefusalReason $refusalReason,
        public ?string $refusalMessage,
        public int $shortfallAmount,
        public int $pendingCount,
    ) {}

    public static function fromStartResult(ImageGenerationStartResultData $result): self
    {
        return new self(
            isStarted: $result->isStarted,
            generationId: $result->generationId,
            refusalReason: $result->refusalReason,
            refusalMessage: $result->isStarted ? null : $result->refusalMessage(),
            shortfallAmount: $result->shortfallAmount,
            pendingCount: $result->pendingCount,
        );
    }
}

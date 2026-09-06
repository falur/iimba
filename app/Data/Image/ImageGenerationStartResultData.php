<?php

declare(strict_types=1);

namespace App\Data\Image;

use App\Enums\ImageGenerationRefusalReason;
use Spatie\LaravelData\Data;

/**
 * Итог запуска генерации. Отказ приходит с причиной и её мерой: недостающей
 * суммой либо числом занятых мест в пределе одновременных генераций.
 */
final class ImageGenerationStartResultData extends Data
{
    public function __construct(
        public bool $isStarted,
        public ?int $generationId = null,
        public int $heldAmount = 0,
        public ?ImageGenerationRefusalReason $refusalReason = null,
        public int $shortfallAmount = 0,
        public int $pendingCount = 0,
    ) {}

    public static function started(int $generationId, int $heldAmount): self
    {
        return new self(isStarted: true, generationId: $generationId, heldAmount: $heldAmount);
    }

    public static function modelUnavailable(): self
    {
        return new self(isStarted: false, refusalReason: ImageGenerationRefusalReason::ModelUnavailable);
    }

    public static function concurrencyLimit(int $pendingCount): self
    {
        return new self(
            isStarted: false,
            refusalReason: ImageGenerationRefusalReason::ConcurrencyLimit,
            pendingCount: $pendingCount,
        );
    }

    public static function sourceImageMissing(): self
    {
        return new self(isStarted: false, refusalReason: ImageGenerationRefusalReason::SourceImageMissing);
    }

    public static function insufficientFunds(int $shortfallAmount): self
    {
        return new self(
            isStarted: false,
            refusalReason: ImageGenerationRefusalReason::InsufficientFunds,
            shortfallAmount: $shortfallAmount,
        );
    }
}

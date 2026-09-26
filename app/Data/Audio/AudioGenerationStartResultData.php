<?php

declare(strict_types=1);

namespace App\Data\Audio;

use App\Enums\MediaGenerationRefusalReason;
use Spatie\LaravelData\Data;

/**
 * Итог запуска генерации аудио. Отказ приходит с причиной и её мерой:
 * недостающей суммой либо числом занятых мест в пределе одновременных
 * генераций.
 */
final class AudioGenerationStartResultData extends Data
{
    public function __construct(
        public bool $isStarted,
        public ?int $generationId = null,
        public int $heldAmount = 0,
        public ?MediaGenerationRefusalReason $refusalReason = null,
        public int $shortfallAmount = 0,
        public int $pendingCount = 0,
    ) {}

    public static function started(int $generationId, int $heldAmount): self
    {
        return new self(isStarted: true, generationId: $generationId, heldAmount: $heldAmount);
    }

    public static function modelUnavailable(): self
    {
        return new self(isStarted: false, refusalReason: MediaGenerationRefusalReason::ModelUnavailable);
    }

    public static function voiceUnavailable(): self
    {
        return new self(isStarted: false, refusalReason: MediaGenerationRefusalReason::VoiceUnavailable);
    }

    public static function promptTooLong(): self
    {
        return new self(isStarted: false, refusalReason: MediaGenerationRefusalReason::PromptTooLong);
    }

    public static function sourceFileMissing(): self
    {
        return new self(isStarted: false, refusalReason: MediaGenerationRefusalReason::SourceFileMissing);
    }

    public static function sourceAudioUnreadable(): self
    {
        return new self(isStarted: false, refusalReason: MediaGenerationRefusalReason::SourceAudioUnreadable);
    }

    public static function sourceFileTooLong(): self
    {
        return new self(isStarted: false, refusalReason: MediaGenerationRefusalReason::SourceFileTooLong);
    }

    public static function concurrencyLimit(int $pendingCount): self
    {
        return new self(
            isStarted: false,
            refusalReason: MediaGenerationRefusalReason::ConcurrencyLimit,
            pendingCount: $pendingCount,
        );
    }

    public static function insufficientFunds(int $shortfallAmount): self
    {
        return new self(
            isStarted: false,
            refusalReason: MediaGenerationRefusalReason::InsufficientFunds,
            shortfallAmount: $shortfallAmount,
        );
    }
}

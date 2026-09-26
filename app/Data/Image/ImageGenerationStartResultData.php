<?php

declare(strict_types=1);

namespace App\Data\Image;

use App\Enums\MediaGenerationRefusalReason;
use App\Support\Money;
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
        public ?MediaGenerationRefusalReason $refusalReason = null,
        public int $shortfallAmount = 0,
        public int $pendingCount = 0,
    ) {}

    /**
     * Причина отказа словами пользователя: что произошло и что с этим делать.
     * Живёт здесь, а не в точке входа: раздел изображений и редактор объясняют
     * один и тот же отказ одинаково.
     */
    public function refusalMessage(): string
    {
        return match ($this->refusalReason) {
            MediaGenerationRefusalReason::ModelUnavailable => 'Модель больше не принимает запросы. Выберите другую.',
            MediaGenerationRefusalReason::ConcurrencyLimit => sprintf(
                'Одновременно выполняется %d генерации. Дождитесь окончания хотя бы одной.',
                $this->pendingCount,
            ),
            MediaGenerationRefusalReason::InsufficientFunds => sprintf(
                'Не хватает %s на балансе. Пополните баланс и повторите запуск.',
                Money::format($this->shortfallAmount),
            ),
            MediaGenerationRefusalReason::SourceFileMissing => 'Добавьте исходное изображение: загрузите файл или выберите готовую генерацию.',
            MediaGenerationRefusalReason::SourceFileTooLong => 'Исходный файл длиннее, чем принимает модель.',
            MediaGenerationRefusalReason::VoiceUnavailable,
            MediaGenerationRefusalReason::PromptTooLong,
            MediaGenerationRefusalReason::SourceAudioUnreadable,
            null => 'Генерация не запущена. Попробуйте ещё раз.',
        };
    }

    public static function started(int $generationId, int $heldAmount): self
    {
        return new self(isStarted: true, generationId: $generationId, heldAmount: $heldAmount);
    }

    public static function modelUnavailable(): self
    {
        return new self(isStarted: false, refusalReason: MediaGenerationRefusalReason::ModelUnavailable);
    }

    public static function concurrencyLimit(int $pendingCount): self
    {
        return new self(
            isStarted: false,
            refusalReason: MediaGenerationRefusalReason::ConcurrencyLimit,
            pendingCount: $pendingCount,
        );
    }

    public static function sourceImageMissing(): self
    {
        return new self(isStarted: false, refusalReason: MediaGenerationRefusalReason::SourceFileMissing);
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

<?php

declare(strict_types=1);

namespace App\Data\Audio;

use Spatie\LaravelData\Data;

/**
 * Итог съёмки образцов звучания: сколько голосов озвучено, сколько провайдер
 * не принял и сколько осталось без образца из-за недоступности провайдера.
 */
final class AudioVoicePreviewResultData extends Data
{
    public function __construct(
        public int $ready = 0,
        public int $unsupported = 0,
        public int $skipped = 0,
    ) {}
}

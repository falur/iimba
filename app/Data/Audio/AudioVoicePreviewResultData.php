<?php

declare(strict_types=1);

namespace App\Data\Audio;

use Spatie\LaravelData\Data;

/**
 * Итог съёмки образцов звучания: сколько голосов озвучено, сколько провайдер
 * не принял, сколько отложено из-за его недоступности и сколько голосов
 * осталось ждать съёмки — предел партии бережёт от обхода всего справочника
 * одним платным запуском.
 */
final class AudioVoicePreviewResultData extends Data
{
    public function __construct(
        public int $ready = 0,
        public int $unsupported = 0,
        public int $skipped = 0,
        public int $remaining = 0,
    ) {}
}

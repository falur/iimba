<?php

declare(strict_types=1);

namespace App\Data\Audio;

use Spatie\LaravelData\Data;

/**
 * Итог переноса голосов одной модели в справочник: сколько голосов заведено
 * и сколько потеряло признак присутствия в перечне.
 */
final class AudioVoiceSyncTallyData extends Data
{
    public function __construct(
        public int $voicesCreated,
        public int $voicesUnlisted,
    ) {}
}

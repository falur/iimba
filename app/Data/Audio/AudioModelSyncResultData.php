<?php

declare(strict_types=1);

namespace App\Data\Audio;

use Spatie\LaravelData\Data;

/**
 * Итог синхронизации каталога аудио-моделей и справочника голосов.
 * При недоступности провайдера каталог остаётся на прежних данных,
 * и все счётчики нулевые.
 */
final class AudioModelSyncResultData extends Data
{
    public function __construct(
        public bool $isProviderAvailable,
        public int $created = 0,
        public int $updated = 0,
        public int $missing = 0,
        public int $unsupported = 0,
        public int $unlisted = 0,
        public int $voicesCreated = 0,
        public int $voicesUnlisted = 0,
    ) {}

    public static function unavailable(): self
    {
        return new self(false);
    }

    public static function completed(
        int $created,
        int $updated,
        int $missing,
        int $unsupported,
        int $unlisted,
        int $voicesCreated,
        int $voicesUnlisted,
    ): self {
        return new self(
            isProviderAvailable: true,
            created: $created,
            updated: $updated,
            missing: $missing,
            unsupported: $unsupported,
            unlisted: $unlisted,
            voicesCreated: $voicesCreated,
            voicesUnlisted: $voicesUnlisted,
        );
    }
}

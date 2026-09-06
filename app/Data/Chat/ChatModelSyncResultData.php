<?php

declare(strict_types=1);

namespace App\Data\Chat;

use Spatie\LaravelData\Data;

/**
 * Итог синхронизации каталога чат-моделей. При недоступности провайдера
 * каталог остаётся на прежних данных, и все счётчики нулевые.
 */
final class ChatModelSyncResultData extends Data
{
    public function __construct(
        public bool $isProviderAvailable,
        public int $created = 0,
        public int $updated = 0,
        public int $missing = 0,
        public int $unlisted = 0,
    ) {}

    public static function unavailable(): self
    {
        return new self(false);
    }

    public static function completed(int $created, int $updated, int $missing, int $unlisted): self
    {
        return new self(isProviderAvailable: true, created: $created, updated: $updated, missing: $missing, unlisted: $unlisted);
    }
}

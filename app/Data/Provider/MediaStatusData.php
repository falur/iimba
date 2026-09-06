<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\MediaFailureReason;
use App\Enums\MediaRequestStatus;
use Spatie\LaravelData\Data;

/**
 * Итог опроса статуса запроса: состояние выполнения либо причина отказа.
 */
final class MediaStatusData extends Data
{
    public function __construct(
        public bool $isKnown,
        public ?MediaRequestStatus $status = null,
        public ?MediaFailureReason $failureReason = null,
    ) {}

    public static function of(MediaRequestStatus $status): self
    {
        return new self(isKnown: true, status: $status);
    }

    public static function failed(MediaFailureReason $reason): self
    {
        return new self(isKnown: false, status: null, failureReason: $reason);
    }
}

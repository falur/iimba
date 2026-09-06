<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\MediaFailureReason;
use Spatie\LaravelData\Data;

/**
 * Итог постановки генерации в очередь провайдера: идентификатор запроса
 * либо причина отказа.
 */
final class MediaSubmissionData extends Data
{
    public function __construct(
        public bool $isSubmitted,
        public ?string $requestId = null,
        public ?MediaFailureReason $failureReason = null,
    ) {}

    public static function submitted(string $requestId): self
    {
        return new self(isSubmitted: true, requestId: $requestId);
    }

    public static function failed(MediaFailureReason $reason): self
    {
        return new self(isSubmitted: false, requestId: null, failureReason: $reason);
    }
}

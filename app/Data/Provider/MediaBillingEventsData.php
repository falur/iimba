<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\MediaFailureReason;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Ответ провайдера на запрос счёта за период. Недоступность возвращается
 * признаком, а не исключением: сверка обязана отличить её от периода,
 * за который провайдер счёта не выставлял, и во втором случае пустой список —
 * законный ответ, а не отказ.
 */
final class MediaBillingEventsData extends Data
{
    /**
     * @param  array<int, MediaBillingEventData>  $events  события счёта за период
     */
    public function __construct(
        public bool $isAvailable,
        #[DataCollectionOf(MediaBillingEventData::class)]
        public array $events = [],
        public ?MediaFailureReason $failureReason = null,
    ) {}

    /**
     * @param  array<int, MediaBillingEventData>  $events
     */
    public static function available(array $events): self
    {
        return new self(isAvailable: true, events: $events);
    }

    public static function unavailable(MediaFailureReason $reason): self
    {
        return new self(isAvailable: false, events: [], failureReason: $reason);
    }
}

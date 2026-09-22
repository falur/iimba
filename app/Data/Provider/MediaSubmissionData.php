<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\MediaFailureReason;
use Spatie\LaravelData\Data;

/**
 * Итог постановки генерации в очередь провайдера: идентификатор запроса
 * либо причина отказа.
 *
 * У двухступенчатого запроса идентификаторов два: провайдер выставляет счёт
 * за каждое обращение отдельно, поэтому идентификатор подготовительной
 * ступени уходит наверх наравне с основным — по нему суточная сверка
 * находит вторую половину фактической себестоимости.
 */
final class MediaSubmissionData extends Data
{
    public function __construct(
        public bool $isSubmitted,
        public ?string $requestId = null,
        public ?MediaFailureReason $failureReason = null,
        public ?string $preparationRequestId = null,
    ) {}

    public static function submitted(string $requestId, ?string $preparationRequestId = null): self
    {
        return new self(isSubmitted: true, requestId: $requestId, preparationRequestId: $preparationRequestId);
    }

    public static function failed(MediaFailureReason $reason): self
    {
        return new self(isSubmitted: false, requestId: null, failureReason: $reason);
    }
}

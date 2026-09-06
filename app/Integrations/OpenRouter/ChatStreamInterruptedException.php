<?php

declare(strict_types=1);

namespace App\Integrations\OpenRouter;

use RuntimeException;
use Throwable;

/**
 * Чтение уже начавшегося потока оборвалось. Живёт внутри слоя интеграции:
 * наружу вместо него уходит результат с причиной завершения.
 */
final class ChatStreamInterruptedException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $isTimeout, ?Throwable $previous = null)
    {
        parent::__construct(message: $message, code: 0, previous: $previous);
    }
}

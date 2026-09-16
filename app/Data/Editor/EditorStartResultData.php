<?php

declare(strict_types=1);

namespace App\Data\Editor;

use Spatie\LaravelData\Data;

/**
 * Итог запуска генерации из редактора: принятый запуск несёт идентификатор
 * генерации, отказ — причину словами вместе с её мерой.
 */
final class EditorStartResultData extends Data
{
    public function __construct(
        public bool $isStarted,
        public ?int $generationId,
        public ?string $refusalMessage,
    ) {}
}

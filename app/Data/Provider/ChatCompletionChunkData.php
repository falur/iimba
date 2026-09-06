<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Текстовый фрагмент потокового ответа. Приходит по мере генерации,
 * накопленный текст собирает сам провайдер.
 */
final class ChatCompletionChunkData extends Data
{
    public function __construct(
        public string $text,
    ) {}
}

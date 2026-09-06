<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Запрос потокового дополнения: код модели и последовательность сообщений
 * контекста, последнее из которых — новое сообщение пользователя.
 */
final class ChatCompletionRequestData extends Data
{
    /**
     * @param  array<int, ChatCompletionMessageData>  $messages
     */
    public function __construct(
        public string $modelCode,
        #[DataCollectionOf(ChatCompletionMessageData::class)]
        public array $messages,
    ) {}
}

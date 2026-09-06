<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\ChatMessageRole;
use Spatie\LaravelData\Data;

/**
 * Одно сообщение контекста запроса. Наружу уходит только роль и текст:
 * ничего, что позволяет опознать пользователя, в запрос не попадает.
 */
final class ChatCompletionMessageData extends Data
{
    public function __construct(
        public ChatMessageRole $role,
        public string $content,
    ) {}
}

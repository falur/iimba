<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Роль сообщения переписки. Системный промпт пользователем не задаётся,
 * поэтому ролей всего две.
 */
enum ChatMessageRole: string
{
    /** Сообщение пользователя. */
    case User = 'user';

    /** Ответ модели. */
    case Assistant = 'assistant';
}

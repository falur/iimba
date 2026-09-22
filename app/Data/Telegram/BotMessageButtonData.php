<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use Spatie\LaravelData\Data;

/**
 * Кнопка сообщения бота, открывающая встроенное приложение. Адрес ведёт
 * на страницу приложения, а не на обычную страницу сайта: нажатие обязано
 * оставлять человека внутри Telegram.
 */
final class BotMessageButtonData extends Data
{
    public function __construct(
        public string $label,
        public string $url,
    ) {}
}

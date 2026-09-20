<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use Spatie\LaravelData\Data;

/**
 * Сообщение бота человеку. Адрес личного чата с ботом — идентификатор
 * пользователя Telegram: другого адреса у бота нет.
 *
 * Состав сообщения ограничен правилом проекта: наружу уходят вид генерации,
 * её исход, причина отказа и адрес страницы генерации. Ни промпта, ни ответа
 * модели, ни адреса почты, ни имени, ни сведений о балансе здесь не бывает —
 * сообщение читает не только владелец аккаунта: уведомление показывает текст
 * на заблокированном экране.
 */
final class BotMessageData extends Data
{
    public function __construct(
        public int $telegramUserId,
        public string $text,
        public ?BotMessageButtonData $button = null,
    ) {}
}

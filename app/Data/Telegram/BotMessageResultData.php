<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use App\Enums\BotMessageOutcome;
use Spatie\LaravelData\Data;

/**
 * Ответ Telegram на отправку сообщения. Недоступность — состояние ответа,
 * а не исключение: отправитель одинаково обрабатывает и отказ провайдера,
 * и молчащую сеть, а блокировку бота получателем отличает от них потому,
 * что она навсегда меняет судьбу подключения.
 */
final class BotMessageResultData extends Data
{
    public function __construct(
        public BotMessageOutcome $outcome,
    ) {}

    public static function sent(): self
    {
        return new self(BotMessageOutcome::Sent);
    }

    /**
     * Бот заблокирован получателем: подключение помечается молчащим,
     * и повторять отправку незачем.
     */
    public static function botBlocked(): self
    {
        return new self(BotMessageOutcome::BotBlocked);
    }

    /**
     * Telegram ответил отказом: запрос до него дошёл, но принят не был.
     */
    public static function refused(): self
    {
        return new self(BotMessageOutcome::Refused);
    }

    /**
     * Telegram или прокси недоступны: исход отправки неизвестен.
     */
    public static function unavailable(): self
    {
        return new self(BotMessageOutcome::Unavailable);
    }

    public function isSent(): bool
    {
        return $this->outcome === BotMessageOutcome::Sent;
    }

    public function isBotBlocked(): bool
    {
        return $this->outcome === BotMessageOutcome::BotBlocked;
    }
}

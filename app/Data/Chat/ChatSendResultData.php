<?php

declare(strict_types=1);

namespace App\Data\Chat;

use App\Enums\ChatMessageStatus;
use App\Enums\ChatSendRefusalReason;
use Spatie\LaravelData\Data;

/**
 * Итог отправки сообщения. Отказ приходит с причиной и её мерой: сколько
 * не хватило на балансе или насколько запрос больше окна контекста.
 * Сбой провайдера отказом не считается — сообщение сохранено, ответ помечен
 * ошибкой, а удержание возвращено целиком.
 */
final class ChatSendResultData extends Data
{
    public function __construct(
        public bool $isSent,
        public ?ChatSendRefusalReason $refusalReason = null,
        public ?ChatMessageStatus $answerStatus = null,
        public ?int $answerMessageId = null,
        public int $shortfallAmount = 0,
        public int $promptEstimate = 0,
        public int $contextLength = 0,
        public int $chargedAmount = 0,
    ) {}

    public static function sent(
        int $answerMessageId,
        ChatMessageStatus $answerStatus,
        int $chargedAmount,
    ): self {
        return new self(
            isSent: true,
            answerStatus: $answerStatus,
            answerMessageId: $answerMessageId,
            chargedAmount: $chargedAmount,
        );
    }

    public static function modelUnavailable(): self
    {
        return new self(isSent: false, refusalReason: ChatSendRefusalReason::ModelUnavailable);
    }

    public static function contextOverflow(int $promptEstimate, int $contextLength): self
    {
        return new self(
            isSent: false,
            refusalReason: ChatSendRefusalReason::ContextOverflow,
            promptEstimate: $promptEstimate,
            contextLength: $contextLength,
        );
    }

    public static function insufficientFunds(int $shortfallAmount): self
    {
        return new self(
            isSent: false,
            refusalReason: ChatSendRefusalReason::InsufficientFunds,
            shortfallAmount: $shortfallAmount,
        );
    }
}

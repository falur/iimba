<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Почему сообщение не ушло. Отказ виден пользователю: он объясняет причину
 * и подсказывает, что можно сделать.
 */
enum ChatSendRefusalReason: string
{
    /** Модель чата больше не принимает новые запросы. */
    case ModelUnavailable = 'model_unavailable';

    /** Запрос вместе с контекстом не помещается в окно контекста модели. */
    case ContextOverflow = 'context_overflow';

    /** Доступного баланса не хватает на удержание. */
    case InsufficientFunds = 'insufficient_funds';
}

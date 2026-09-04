<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Итог сверки одноразового кода.
 */
enum LoginCodeVerificationStatus: string
{
    /** Код верен, аккаунт аутентифицирован. */
    case Authenticated = 'authenticated';

    /** Код неверен, попытки ещё остались. */
    case Invalid = 'invalid';

    /** Действующего кода на адрес нет: он не запрашивался, уже использован или отменён новым. */
    case Missing = 'missing';

    /** Срок действия кода истёк. */
    case Expired = 'expired';

    /** Исчерпаны пять попыток ввода. */
    case AttemptsExhausted = 'attempts_exhausted';

    /**
     * Нужен новый код: продолжать ввод текущего бессмысленно.
     */
    public function requiresNewCode(): bool
    {
        return match ($this) {
            self::Missing, self::Expired, self::AttemptsExhausted => true,
            self::Authenticated, self::Invalid => false,
        };
    }
}

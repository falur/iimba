<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use Spatie\LaravelData\Data;

/**
 * Итог обращения страницы-приёмника. Отказ один на все причины: неудачная
 * проверка подписи, просроченные данные запуска и заблокированный аккаунт
 * отвечают одинаково — по ответу нельзя узнать состояние аккаунта.
 */
final class MiniAppEntryResultData extends Data
{
    /**
     * @param  string|null  $destination  куда уходит браузер: кабинет, шаг профиля или вход по коду
     */
    public function __construct(
        public bool $isAccepted,
        public ?string $destination = null,
    ) {}

    public static function accepted(string $destination): self
    {
        return new self(isAccepted: true, destination: $destination);
    }

    public static function refused(): self
    {
        return new self(isAccepted: false);
    }
}

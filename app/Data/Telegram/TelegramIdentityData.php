<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use Spatie\LaravelData\Data;

/**
 * Кто человек в Telegram. Идентификатор служит и адресом личного чата с ботом,
 * а имя с учётным именем приходят от Telegram и обновляются при каждом
 * подключении: человек мог сменить их с прошлого раза.
 */
final class TelegramIdentityData extends Data
{
    public function __construct(
        public int $telegramUserId,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $username = null,
    ) {}

    /**
     * Опознание по данным запуска встроенного приложения.
     */
    public static function fromLaunch(MiniAppLaunchData $launch): self
    {
        return new self(
            telegramUserId: $launch->telegramUserId,
            firstName: $launch->firstName,
            lastName: $launch->lastName,
            username: $launch->username,
        );
    }
}

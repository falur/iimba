<?php

declare(strict_types=1);

namespace App\Data\Auth;

use Spatie\LaravelData\Data;

/**
 * Личность человека у провайдера: всё, что приложение о нём спрашивает.
 * Адрес почты необязателен — профиль без подтверждённого адреса вход
 * не открывает, но отличить такой возврат от сбоя обмена нужно.
 */
final class SocialIdentityData extends Data
{
    public function __construct(
        public string $providerUserId,
        public ?string $email,
        public ?string $name,
    ) {}
}

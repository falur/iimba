<?php

declare(strict_types=1);

namespace App\Data\Auth;

use Spatie\LaravelData\Data;

/**
 * Запрос одноразового кода: адрес и источник запроса, по которому считается часовой лимит.
 */
final class LoginCodeRequestData extends Data
{
    public function __construct(
        public string $email,
        public string $requestSource,
    ) {}
}

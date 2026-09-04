<?php

declare(strict_types=1);

namespace App\Data\Auth;

use Spatie\LaravelData\Data;

/**
 * Сверка кода: адрес и введённый шестизначный код.
 */
final class LoginCodeVerificationRequestData extends Data
{
    public function __construct(
        public string $email,
        public string $code,
    ) {}
}

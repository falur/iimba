<?php

declare(strict_types=1);

namespace App\Data\Auth;

use Spatie\LaravelData\Attributes\Validation\Digits;
use Spatie\LaravelData\Attributes\Validation\Email;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

/**
 * Сверка кода: адрес и введённый шестизначный код.
 */
final class LoginCodeVerificationRequestData extends Data
{
    public function __construct(
        #[Required, Email, Max(255)]
        public string $email,
        #[Required, Digits(6)]
        public string $code,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'email' => 'адрес почты',
            'code' => 'код',
        ];
    }
}

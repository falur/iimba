<?php

declare(strict_types=1);

namespace App\Data\Auth;

use Spatie\LaravelData\Attributes\Validation\Email;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\WithoutValidation;
use Spatie\LaravelData\Data;

/**
 * Запрос одноразового кода: адрес и источник запроса, по которому считается часовой лимит.
 */
final class LoginCodeRequestData extends Data
{
    public function __construct(
        #[Required, Email, Max(255)]
        public string $email,
        #[WithoutValidation]
        public string $requestSource,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'email' => 'адрес почты',
        ];
    }
}

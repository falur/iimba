<?php

declare(strict_types=1);

namespace App\Data\Auth;

use App\Enums\LoginCodeVerificationStatus;
use Spatie\LaravelData\Data;

/**
 * Итог сверки кода. `remainingAttempts` заполнен только при неверном коде.
 */
final class LoginCodeVerificationResultData extends Data
{
    public function __construct(
        public LoginCodeVerificationStatus $status,
        public ?int $remainingAttempts = null,
    ) {}

    public static function authenticated(): self
    {
        return new self(LoginCodeVerificationStatus::Authenticated);
    }

    public static function invalid(int $remainingAttempts): self
    {
        return new self(status: LoginCodeVerificationStatus::Invalid, remainingAttempts: $remainingAttempts);
    }

    public static function of(LoginCodeVerificationStatus $status): self
    {
        return new self($status);
    }

    public function isAuthenticated(): bool
    {
        return $this->status === LoginCodeVerificationStatus::Authenticated;
    }
}

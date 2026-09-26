<?php

declare(strict_types=1);

namespace App\Data\Auth;

use App\Enums\SocialLoginStatus;
use Spatie\LaravelData\Data;

/**
 * Итог входа через соцсеть. Куда вести человека дальше, точка входа решает
 * по состоянию его аккаунта, как и при входе по коду.
 */
final class SocialLoginResultData extends Data
{
    public function __construct(
        public SocialLoginStatus $status,
    ) {}

    public static function of(SocialLoginStatus $status): self
    {
        return new self($status);
    }

    public static function authenticated(): self
    {
        return new self(SocialLoginStatus::Authenticated);
    }

    public function isAuthenticated(): bool
    {
        return $this->status->isAuthenticated();
    }
}

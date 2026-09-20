<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\SocialProvider;
use App\Integrations\Contracts\SocialIdentityProvider;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Адрес страницы согласия провайдера: с него начинается вход через соцсеть.
 * К провайдеру ходит только Action, точка входа зовёт его.
 */
final class BuildSocialConsentUrl
{
    use AsAction;

    public function __construct(
        private readonly SocialIdentityProvider $identityProvider,
    ) {}

    public function handle(SocialProvider $provider): string
    {
        return $this->identityProvider->consentUrl($provider);
    }
}

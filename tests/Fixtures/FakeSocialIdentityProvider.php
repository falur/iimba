<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Data\Auth\SocialIdentityResultData;
use App\Enums\SocialProvider;
use App\Integrations\Contracts\SocialIdentityProvider;

/**
 * Подделка провайдера входа: тест сам говорит, что принёс возврат, и в сеть
 * не ходит. Настоящий протокол согласия проверять нечем — его знает только
 * сторона провайдера.
 */
final class FakeSocialIdentityProvider implements SocialIdentityProvider
{
    public function __construct(
        private readonly SocialIdentityResultData $result,
        private readonly string $consentUrl = 'https://provider.test/consent',
    ) {}

    public function consentUrl(SocialProvider $provider): string
    {
        return $this->consentUrl.'?provider='.$provider->value;
    }

    public function identity(SocialProvider $provider): SocialIdentityResultData
    {
        return $this->result;
    }
}

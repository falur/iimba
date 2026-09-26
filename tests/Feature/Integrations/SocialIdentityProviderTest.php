<?php

declare(strict_types=1);

use App\Enums\SocialLoginStatus;
use App\Enums\SocialProvider;
use App\Integrations\Socialite\SocialiteIdentityProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * Настоящая реализация контракта на подменённой фабрике Socialite: разбор
 * возврата выполняет сам класс, а в сеть тест не ходит — драйвер провайдера
 * отдаёт то, что сказал тест. Возврат приходит в адресе, поэтому запрос
 * приложения подменяется вместе с ним.
 */
function socialiteIdentityProvider(SocialProvider $provider, string $return = ''): SocialiteIdentityProvider
{
    app()->instance('request', Request::create(sprintf('/auth/%s/callback%s', $provider->value, $return)));

    return app(SocialiteIdentityProvider::class);
}

/**
 * Профиль, который отдаёт драйвер провайдера в ответ на обмен.
 */
function socialiteProfile(?string $id, ?string $email, ?string $name): SocialiteUser
{
    $profile = new SocialiteUser;

    $profile->id = $id;
    $profile->email = $email;
    $profile->name = $name;

    return $profile;
}

test('возврат с согласием превращается в личность профиля', function (): void {
    Socialite::fake(SocialProvider::VkId->value, socialiteProfile(
        id: '100',
        email: 'человек@iimba.local',
        name: 'Человек Обычный',
    ));

    $result = socialiteIdentityProvider(SocialProvider::VkId, '?code=granted')->identity(SocialProvider::VkId);

    expect($result->refusal)->toBeNull()
        ->and($result->identity?->providerUserId)->toBe('100')
        ->and($result->identity?->email)->toBe('человек@iimba.local')
        ->and($result->identity?->name)->toBe('Человек Обычный');
});

test('пустые поля профиля становятся отсутствующими значениями', function (): void {
    Socialite::fake(SocialProvider::Yandex->value, socialiteProfile(id: '  200  ', email: '   ', name: ''));

    $result = socialiteIdentityProvider(SocialProvider::Yandex, '?code=granted')->identity(SocialProvider::Yandex);

    expect($result->identity?->providerUserId)->toBe('200')
        ->and($result->identity?->email)->toBeNull()
        ->and($result->identity?->name)->toBeNull();
});

test('отказ человека в окне согласия остаётся его решением и в журнал не идёт', function (): void {
    Log::spy();

    $result = socialiteIdentityProvider(SocialProvider::VkId, '?error=access_denied&error_description=denied')
        ->identity(SocialProvider::VkId);

    expect($result->identity)->toBeNull()
        ->and($result->refusal)->toBe(SocialLoginStatus::DeclinedByPerson);

    Log::shouldNotHaveReceived('error');
});

test('сбой на стороне провайдера отказом человека не считается и пишется в журнал', function (): void {
    Log::spy();

    $result = socialiteIdentityProvider(SocialProvider::Yandex, '?error=server_error&error_description=upstream')
        ->identity(SocialProvider::Yandex);

    expect($result->identity)->toBeNull()
        ->and($result->refusal)->toBe(SocialLoginStatus::ExchangeFailed);

    Log::shouldHaveReceived('error')->once()->withArgs(
        static fn (string $message, array $context): bool => $context['provider'] === SocialProvider::Yandex->value
            && $context['reason'] === 'server_error',
    );
});

test('снятое право на выдачу адреса почты приходит тем же путём и тоже пишется в журнал', function (): void {
    Log::spy();

    $result = socialiteIdentityProvider(SocialProvider::VkId, '?error=invalid_scope')->identity(SocialProvider::VkId);

    expect($result->refusal)->toBe(SocialLoginStatus::ExchangeFailed);

    Log::shouldHaveReceived('error')->once()->withArgs(
        static fn (string $message, array $context): bool => $context['reason'] === 'invalid_scope',
    );
});

test('несовпавшее состояние запроса не роняет страницу, а становится неудачей обмена', function (): void {
    Log::spy();

    Socialite::fake(SocialProvider::VkId->value, static fn (): never => throw new InvalidStateException);

    $result = socialiteIdentityProvider(SocialProvider::VkId, '?code=granted')->identity(SocialProvider::VkId);

    expect($result->identity)->toBeNull()
        ->and($result->refusal)->toBe(SocialLoginStatus::ExchangeFailed);

    Log::shouldHaveReceived('error')->once()->withArgs(
        static fn (string $message, array $context): bool => $context['reason'] === InvalidStateException::class,
    );
});

test('профиль без идентификатора личностью не становится', function (): void {
    Log::spy();

    Socialite::fake(SocialProvider::Yandex->value, socialiteProfile(id: null, email: 'человек@iimba.local', name: 'Человек'));

    $result = socialiteIdentityProvider(SocialProvider::Yandex, '?code=granted')->identity(SocialProvider::Yandex);

    expect($result->identity)->toBeNull()
        ->and($result->refusal)->toBe(SocialLoginStatus::ExchangeFailed);

    Log::shouldHaveReceived('error')->once();
});

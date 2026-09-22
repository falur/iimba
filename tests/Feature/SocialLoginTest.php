<?php

declare(strict_types=1);

use App\Actions\Auth\AuthenticateWithSocialAccount;
use App\Actions\Auth\BuildSocialConsentUrl;
use App\Data\Auth\SocialIdentityResultData;
use App\Enums\SocialLoginStatus;
use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use App\Models\User;

/**
 * Вход через названную соцсеть тем возвратом, который задал тест.
 */
function loginWithSocial(SocialProvider $provider = SocialProvider::VkId): SocialLoginStatus
{
    return app(AuthenticateWithSocialAccount::class)->handle($provider)->status;
}

test('первый вход неизвестным профилем заводит аккаунт с привязкой и именем из профиля', function (): void {
    fakeSocialIdentity(socialIdentity(providerUserId: '100', email: 'new@iimba.local', name: 'Новый Человек'));

    expect(loginWithSocial())->toBe(SocialLoginStatus::Authenticated);

    $account = User::query()->where(column: 'email', operator: '=', value: 'new@iimba.local')->sole();

    expect(User::query()->count())->toBe(1)
        ->and($account->name)->toBe('Новый Человек')
        ->and($account->email_verified_at)->not->toBeNull()
        ->and($account->last_login_at)->not->toBeNull()
        ->and($account->hasCompletedProfile())->toBeFalse()
        ->and($account->socialAccounts()->where(column: 'provider', operator: '=', value: SocialProvider::VkId)->count())->toBe(1);

    $this->assertAuthenticatedAs($account);
});

test('повторный вход тем же профилем входит в тот же аккаунт и второго не создаёт', function (): void {
    fakeSocialIdentity(socialIdentity(providerUserId: '100', email: 'new@iimba.local', name: 'Новый Человек'));

    loginWithSocial();
    $first = User::query()->sole();

    $this->app->make('auth')->guard()->logout();

    expect(loginWithSocial())->toBe(SocialLoginStatus::Authenticated)
        ->and(User::query()->count())->toBe(1)
        ->and(SocialAccount::query()->count())->toBe(1);

    $this->assertAuthenticatedAs($first->fresh() ?? $first);
});

test('профиль с адресом существующего аккаунта привязывается к нему и не переписывает имя', function (): void {
    $account = User::factory()->create([
        'email' => 'known@iimba.local',
        'name' => 'Прежнее Имя',
        'balance' => 12_345,
    ]);

    fakeSocialIdentity(socialIdentity(providerUserId: '200', email: 'known@iimba.local', name: 'Имя Из Соцсети'));

    expect(loginWithSocial(SocialProvider::Yandex))->toBe(SocialLoginStatus::Authenticated)
        ->and(User::query()->count())->toBe(1);

    $account->refresh();

    expect($account->name)->toBe('Прежнее Имя')
        ->and($account->balance)->toBe(12_345)
        ->and($account->socialAccounts()->count())->toBe(1);

    $this->assertAuthenticatedAs($account);
});

test('адрес профиля приводится к нижнему регистру, как при входе по коду', function (): void {
    $account = User::factory()->create(['email' => 'known@iimba.local']);

    fakeSocialIdentity(socialIdentity(providerUserId: '300', email: '  Known@Iimba.Local  ', name: null));

    expect(loginWithSocial())->toBe(SocialLoginStatus::Authenticated)
        ->and(User::query()->count())->toBe(1);

    $this->assertAuthenticatedAs($account);
});

test('заблокированный аккаунт не входит по своей привязке', function (): void {
    $account = User::factory()->blocked()->create(['email' => 'blocked@iimba.local']);
    SocialAccount::factory()->for($account)->provider(SocialProvider::VkId)->create(['provider_user_id' => '400']);

    fakeSocialIdentity(socialIdentity(providerUserId: '400', email: 'blocked@iimba.local', name: null));

    expect(loginWithSocial())->toBe(SocialLoginStatus::AccountBlocked);

    $this->assertGuest();
});

test('заблокированный аккаунт не входит по совпадению адреса и привязки не получает', function (): void {
    User::factory()->blocked()->create(['email' => 'blocked@iimba.local']);

    fakeSocialIdentity(socialIdentity(providerUserId: '500', email: 'blocked@iimba.local', name: null));

    expect(loginWithSocial())->toBe(SocialLoginStatus::AccountBlocked)
        ->and(SocialAccount::query()->count())->toBe(0);

    $this->assertGuest();
});

test('личность без адреса почты не создаёт ни аккаунта, ни привязки', function (): void {
    fakeSocialIdentity(socialIdentity(providerUserId: '600', email: null, name: 'Без Почты'));

    expect(loginWithSocial())->toBe(SocialLoginStatus::EmailMissing)
        ->and(User::query()->count())->toBe(0)
        ->and(SocialAccount::query()->count())->toBe(0);

    $this->assertGuest();
});

test('отказ человека в окне провайдера ничего не создаёт', function (): void {
    fakeSocialIdentity(SocialIdentityResultData::declined());

    expect(loginWithSocial())->toBe(SocialLoginStatus::DeclinedByPerson)
        ->and(User::query()->count())->toBe(0)
        ->and(SocialAccount::query()->count())->toBe(0);

    $this->assertGuest();
});

test('сбой обмена возврата на личность ничего не создаёт', function (): void {
    fakeSocialIdentity(SocialIdentityResultData::failed());

    expect(loginWithSocial())->toBe(SocialLoginStatus::ExchangeFailed)
        ->and(User::query()->count())->toBe(0)
        ->and(SocialAccount::query()->count())->toBe(0);

    $this->assertGuest();
});

test('второй профиль того же провайдера отклоняется и прежнюю привязку не заменяет', function (): void {
    $account = User::factory()->create(['email' => 'known@iimba.local']);
    SocialAccount::factory()->for($account)->provider(SocialProvider::VkId)->create(['provider_user_id' => '700']);

    fakeSocialIdentity(socialIdentity(providerUserId: '701', email: 'known@iimba.local', name: null));

    expect(loginWithSocial())->toBe(SocialLoginStatus::ProviderAlreadyLinked)
        ->and(SocialAccount::query()->count())->toBe(1)
        ->and(SocialAccount::query()->sole()->provider_user_id)->toBe('700');

    $this->assertGuest();
});

test('привязка второй соцсети к тому же аккаунту проходит', function (): void {
    $account = User::factory()->create(['email' => 'known@iimba.local']);
    SocialAccount::factory()->for($account)->provider(SocialProvider::VkId)->create(['provider_user_id' => '800']);

    fakeSocialIdentity(socialIdentity(providerUserId: '801', email: 'known@iimba.local', name: null));

    expect(loginWithSocial(SocialProvider::Yandex))->toBe(SocialLoginStatus::Authenticated)
        ->and($account->socialAccounts()->count())->toBe(2);

    $this->assertAuthenticatedAs($account);
});

test('адрес страницы согласия приходит от провайдера', function (): void {
    fakeSocialIdentity(SocialIdentityResultData::failed());

    expect(app(BuildSocialConsentUrl::class)->handle(SocialProvider::Yandex))
        ->toBe('https://provider.test/consent?provider=yandex');
});

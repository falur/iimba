<?php

declare(strict_types=1);

use App\Data\Auth\SocialIdentityResultData;
use App\Enums\SocialProvider;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Profile;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

/**
 * Выдать провайдеру учётные данные: без них кнопки на странице входа нет.
 */
function configureSocialProvider(SocialProvider $provider): void
{
    Config::set(sprintf('services.%s.client_id', $provider->value), 'client-id');
    Config::set(sprintf('services.%s.client_secret', $provider->value), 'client-secret');
}

test('шаг адреса показывает кнопки настроенных провайдеров', function (): void {
    configureSocialProvider(SocialProvider::VkId);
    configureSocialProvider(SocialProvider::Yandex);

    Livewire::test(Login::class)
        ->assertSeeText('Войти через ВКонтакте')
        ->assertSeeText('Войти через Яндекс')
        ->assertSeeHtml(route('auth.social.redirect', SocialProvider::VkId))
        ->assertSeeHtml(route('auth.social.redirect', SocialProvider::Yandex));
});

test('кнопки идут в порядке перечисления: Яндекс первым', function (): void {
    foreach (SocialProvider::cases() as $provider) {
        configureSocialProvider($provider);
    }

    Livewire::test(Login::class)->assertSeeHtmlInOrder([
        route('auth.social.redirect', SocialProvider::Yandex),
        route('auth.social.redirect', SocialProvider::MailRu),
        route('auth.social.redirect', SocialProvider::VkId),
        route('auth.social.redirect', SocialProvider::OkRu),
    ]);
});

test('кнопки провайдера без учётных данных на странице нет', function (): void {
    Config::set('services.vkid.client_id', '');
    configureSocialProvider(SocialProvider::Yandex);

    Livewire::test(Login::class)
        ->assertDontSeeText('Войти через ВКонтакте')
        ->assertSeeText('Войти через Яндекс');
});

test('на шаге ввода кода кнопок провайдеров нет', function (): void {
    configureSocialProvider(SocialProvider::VkId);
    configureSocialProvider(SocialProvider::Yandex);

    Livewire::test(Login::class)
        ->set('step', Login::STEP_CODE)
        ->assertDontSeeText('Войти через ВКонтакте')
        ->assertDontSeeText('Войти через Яндекс');
});

test('маршрут перенаправления уводит на страницу согласия провайдера', function (): void {
    fakeSocialIdentity(SocialIdentityResultData::failed());

    $this->get(route('auth.social.redirect', SocialProvider::VkId))
        ->assertRedirect('https://provider.test/consent?provider=vkid');
});

test('одно приложение VK ID открывает согласие своим способом входа', function (SocialProvider $provider): void {
    configureSocialProvider($provider);

    $this->get(route('auth.social.redirect', $provider))
        ->assertRedirectContains('id.vk.ru/authorize')
        ->assertRedirectContains('provider='.$provider->value);
})->with([
    'ВКонтакте' => SocialProvider::VkId,
    'Одноклассники' => SocialProvider::OkRu,
    'Mail' => SocialProvider::MailRu,
]);

test('согласие Яндекса способом входа VK ID не сопровождается', function (): void {
    configureSocialProvider(SocialProvider::Yandex);

    $response = $this->get(route('auth.social.redirect', SocialProvider::Yandex));

    $response->assertRedirectContains('oauth.yandex.ru/authorize');
    expect($response->headers->get('Location'))->not->toContain('provider=');
});

test('возврат неизвестного профиля заводит аккаунт и ведёт на шаг профиля с именем из соцсети', function (): void {
    fakeSocialIdentity(socialIdentity(providerUserId: '100', email: 'new@iimba.local', name: 'Новый Человек'));

    $this->get(route('auth.social.callback', SocialProvider::VkId))->assertRedirect(route('profile'));

    $account = User::query()->sole();

    expect($account->name)->toBe('Новый Человек')
        ->and($account->socialAccounts()->count())->toBe(1);

    $this->assertAuthenticatedAs($account);

    $this->get(route('profile'))->assertOk();

    Livewire::test(Profile::class)->assertSet('name', 'Новый Человек');
});

test('возврат известного профиля ведёт в разделы генерации', function (): void {
    $account = User::factory()->create(['email' => 'known@iimba.local']);
    SocialAccount::factory()->for($account)->provider(SocialProvider::Yandex)->create(['provider_user_id' => '200']);

    fakeSocialIdentity(socialIdentity(providerUserId: '200', email: 'known@iimba.local', name: null));

    $this->get(route('auth.social.callback', SocialProvider::Yandex))->assertRedirect(route('app'));

    $this->assertAuthenticatedAs($account);
});

test('каждый отказ возвращает на вход со своим сообщением', function (SocialIdentityResultData $result, string $notice): void {
    User::factory()->blocked()->create(['email' => 'blocked@iimba.local']);
    $known = User::factory()->create(['email' => 'known@iimba.local']);
    SocialAccount::factory()->for($known)->provider(SocialProvider::VkId)->create(['provider_user_id' => '900']);

    fakeSocialIdentity($result);

    $this->get(route('auth.social.callback', SocialProvider::VkId))
        ->assertRedirect(route('login'))
        ->assertSessionHas('notice', $notice);

    $this->assertGuest();
})->with([
    'отказ в окне провайдера' => [
        fn (): SocialIdentityResultData => SocialIdentityResultData::declined(),
        'Вход через ВКонтакте отменён.',
    ],
    'сбой обмена возврата' => [
        fn (): SocialIdentityResultData => SocialIdentityResultData::failed(),
        'Не удалось войти через ВКонтакте. Попробуйте ещё раз или войдите по коду.',
    ],
    'профиль без адреса почты' => [
        fn (): SocialIdentityResultData => socialIdentity(providerUserId: '901', email: null, name: null),
        'У профиля ВКонтакте нет подтверждённого адреса почты. Войдите по коду.',
    ],
    'заблокированный аккаунт' => [
        fn (): SocialIdentityResultData => socialIdentity(providerUserId: '902', email: 'blocked@iimba.local', name: null),
        'Аккаунт заблокирован. По вопросам доступа напишите в поддержку.',
    ],
    'второй профиль того же провайдера' => [
        fn (): SocialIdentityResultData => socialIdentity(providerUserId: '903', email: 'known@iimba.local', name: null),
        'К этому адресу уже привязан другой профиль ВКонтакте. Войдите по коду.',
    ],
]);

test('сообщение об отказе видно на странице входа', function (): void {
    fakeSocialIdentity(SocialIdentityResultData::declined());

    $this->get(route('auth.social.callback', SocialProvider::Yandex))->assertRedirect(route('login'));

    Livewire::test(Login::class)->assertSeeText('Вход через Яндекс отменён.');
});

test('неизвестное значение провайдера в адресе даёт 404', function (string $uri): void {
    $this->get($uri)->assertNotFound();
})->with([
    '/auth/telegram/redirect',
    '/auth/telegram/callback',
    '/auth/vk/redirect',
]);

test('вошедший на маршруты входа через соцсеть не попадает', function (string $routeName): void {
    $this->actingAs(User::factory()->create());

    fakeSocialIdentity(socialIdentity(providerUserId: '1000', email: 'other@iimba.local', name: null));

    $this->get(route($routeName, SocialProvider::VkId))->assertRedirect();

    expect(SocialAccount::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(1);
})->with(['auth.social.redirect', 'auth.social.callback']);

test('предел частоты закрывает маршрут после нормы обращений с одного источника', function (): void {
    Config::set('auth.social_login.requests_per_minute', 2);

    fakeSocialIdentity(SocialIdentityResultData::declined());

    $this->get(route('auth.social.callback', SocialProvider::VkId))->assertRedirect(route('login'));
    $this->get(route('auth.social.callback', SocialProvider::VkId))->assertRedirect(route('login'));
    $this->get(route('auth.social.callback', SocialProvider::VkId))->assertStatus(429);
});

<?php

declare(strict_types=1);

use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\QueryException;
use Laravel\Socialite\Contracts\Factory as Socialite;
use SocialiteProviders\VKID\Provider as VkIdProvider;
use SocialiteProviders\Yandex\Provider as YandexProvider;

test('привязка соцсети создаётся и читается вместе с аккаунтом', function (): void {
    $account = User::factory()->create();

    $link = new SocialAccount;
    $link->user()->associate($account);
    $link->provider = SocialProvider::Yandex;
    $link->provider_user_id = '4815162342';
    $link->save();

    $stored = SocialAccount::query()
        ->where(column: 'provider', operator: '=', value: SocialProvider::Yandex)
        ->where(column: 'provider_user_id', operator: '=', value: '4815162342')
        ->firstOrFail();

    expect($stored->provider)->toBe(SocialProvider::Yandex)
        ->and($stored->user->getKey())->toBe($account->getKey())
        ->and($account->socialAccounts()->count())->toBe(1);
});

test('один профиль соцсети не принадлежит двум аккаунтам', function (): void {
    SocialAccount::factory()->create([
        'provider' => SocialProvider::VkId,
        'provider_user_id' => '777',
    ]);

    expect(fn (): SocialAccount => SocialAccount::factory()->create([
        'provider' => SocialProvider::VkId,
        'provider_user_id' => '777',
    ]))->toThrow(QueryException::class);
});

test('у аккаунта не больше одной привязки на провайдера', function (): void {
    $account = User::factory()->create();

    SocialAccount::factory()->for($account)->provider(SocialProvider::VkId)->create();

    expect(fn (): SocialAccount => SocialAccount::factory()
        ->for($account)
        ->provider(SocialProvider::VkId)
        ->create())->toThrow(QueryException::class);
});

test('разные провайдеры уживаются на одном аккаунте', function (): void {
    $account = User::factory()->create();

    SocialAccount::factory()->for($account)->provider(SocialProvider::VkId)->create();
    SocialAccount::factory()->for($account)->provider(SocialProvider::Yandex)->create();

    expect($account->socialAccounts()->count())->toBe(2);
});

test('удаление аккаунта уносит его привязки', function (): void {
    $account = User::factory()->create();
    SocialAccount::factory()->for($account)->create();

    $account->delete();

    expect(SocialAccount::query()->count())->toBe(0);
});

test('драйвер каждого провайдера разрешается по значению перечисления', function (SocialProvider $provider, string $driverClass): void {
    expect(app(Socialite::class)->driver($provider->value))->toBeInstanceOf($driverClass);
})->with([
    'ВКонтакте' => [SocialProvider::VkId, VkIdProvider::class],
    'Одноклассники' => [SocialProvider::OkRu, VkIdProvider::class],
    'Mail' => [SocialProvider::MailRu, VkIdProvider::class],
    'Яндекс' => [SocialProvider::Yandex, YandexProvider::class],
]);

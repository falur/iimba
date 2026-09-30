<?php

declare(strict_types=1);

use App\Actions\Telegram\LinkTelegramAccount;
use App\Actions\Telegram\SendBotMessage;
use App\Data\Telegram\TelegramIdentityData;
use App\Enums\QueueName;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Profile;
use App\Mail\LoginCodeMail;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Support\MiniAppSession;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function (): void {
    Config::set('telegram.bot_token', '4242:test-bot-token');
    Config::set('telegram.api_url', 'https://telegram.test');
    Config::set('telegram.proxy', 'http://proxy.test:4888');
    Config::set('telegram.launch_data_lifetime_minutes', 60);

    Http::preventStrayRequests();
});

/**
 * Подписанные данные запуска встроенного приложения: их собирает Telegram —
 * поля по возрастанию имени через перевод строки, подпись ключом из токена бота.
 *
 * @param  array<string, string>  $overrides
 */
function launchData(int $telegramUserId = 777_000_111, array $overrides = []): string
{
    $fields = [
        'auth_date' => (string) now()->getTimestamp(),
        'chat_instance' => '-1234567890123456789',
        'chat_type' => 'private',
        // Подпись открытым ключом Telegram приходит вместе с остальными полями
        // с Bot API 8.0 и входит в проверяемую строку наравне с ними.
        'signature' => 'Qm90QXBpOFNpZ25hdHVyZUV4YW1wbGU',
        'user' => json_encode([
            'id' => $telegramUserId,
            'first_name' => 'Иван',
            'last_name' => 'Петров',
            'username' => 'ivan',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ...$overrides,
    ];

    ksort($fields);

    $checkString = implode("\n", array_map(
        static fn (string $key, string $value): string => $key.'='.$value,
        array_keys($fields),
        $fields,
    ));

    $secret = hash_hmac(algo: 'sha256', data: '4242:test-bot-token', key: 'WebAppData', binary: true);
    $fields['hash'] = hash_hmac(algo: 'sha256', data: $checkString, key: $secret);

    return http_build_query($fields);
}

/**
 * Код входа из письма, поставленного в очередь.
 */
function miniAppLoginCode(): string
{
    $code = null;

    Mail::assertQueued(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code): bool {
        $code = $mail->code;

        return true;
    });

    return (string) $code;
}

test('страница-приёмник открыта всем и подключает мост Telegram', function (): void {
    $this->get('/telegram')
        ->assertOk()
        ->assertSee('https://telegram.org/js/telegram-web-app.js', escape: false)
        ->assertSee('iimbaTelegramEntry', escape: false)
        // Alpine приходит вместе со скриптом Livewire, а компонентов на странице
        // нет: без явного `@livewireScripts` разметка `x-data` не развернулась бы,
        // и вход не начался бы — на сервере это не видно.
        ->assertSee('livewire/livewire', escape: false);
});

test('подключённый аккаунт входит в кабинет сам', function (): void {
    $telegramAccount = TelegramAccount::factory()
        ->for(User::factory()->create(['name' => 'Иван', 'consent_at' => now()]))
        ->create(['telegram_user_id' => 777_000_111]);

    $this->postJson(route('telegram.enter'), ['initData' => launchData()])
        ->assertOk()
        ->assertJson(['redirect' => route('app')]);

    expect(auth()->id())->toBe($telegramAccount->user_id)
        ->and(session()->get(MiniAppSession::FLAG_KEY))->toBeTrue();
});

test('вход уводит на адрес назначения, когда он передан', function (): void {
    TelegramAccount::factory()
        ->for(User::factory()->create(['name' => 'Иван', 'consent_at' => now()]))
        ->create(['telegram_user_id' => 777_000_111]);

    $this->postJson(route('telegram.enter'), [
        'initData' => launchData(),
        'destination' => '/app/images/42',
    ])->assertOk()->assertJson(['redirect' => '/app/images/42']);
});

test('ранее отправленная кнопка Telegram ведёт на новый адрес генерации', function (string $destination, string $redirect): void {
    TelegramAccount::factory()
        ->for(User::factory()->create(['name' => 'Иван', 'consent_at' => now()]))
        ->create(['telegram_user_id' => 777_000_111]);

    $this->postJson(route('telegram.enter'), [
        'initData' => launchData(),
        'destination' => $destination,
    ])->assertOk()->assertJson(['redirect' => $redirect]);
})->with([
    ['/images/42', '/app/images/42'],
    ['/video/42', '/app/video/42'],
    ['/audio/42', '/app/audio/42'],
]);

test('адрес назначения на чужой узел не принимается', function (string $destination): void {
    TelegramAccount::factory()
        ->for(User::factory()->create(['name' => 'Иван', 'consent_at' => now()]))
        ->create(['telegram_user_id' => 777_000_111]);

    $this->postJson(route('telegram.enter'), [
        'initData' => launchData(),
        'destination' => $destination,
    ])->assertStatus(422);
})->with(['//evil.test/images', 'https://evil.test', '/\\evil.test']);

test('незаполненный профиль ведёт на свой шаг, а не в кабинет', function (): void {
    TelegramAccount::factory()
        ->for(User::factory()->create(['name' => null, 'consent_at' => null]))
        ->create(['telegram_user_id' => 777_000_111]);

    $this->postJson(route('telegram.enter'), ['initData' => launchData(), 'destination' => '/app/images/42'])
        ->assertOk()
        ->assertJson(['redirect' => route('profile')]);
});

test('подделанные данные запуска входа не открывают', function (): void {
    TelegramAccount::factory()
        ->for(User::factory()->create(['name' => 'Иван', 'consent_at' => now()]))
        ->create(['telegram_user_id' => 777_000_111]);

    $forged = str_replace(search: '777000111', replace: '777000222', subject: launchData());

    $this->postJson(route('telegram.enter'), ['initData' => $forged])->assertUnauthorized();

    expect(auth()->check())->toBeFalse();
});

test('просроченные данные запуска входа не открывают', function (): void {
    TelegramAccount::factory()
        ->for(User::factory()->create(['name' => 'Иван', 'consent_at' => now()]))
        ->create(['telegram_user_id' => 777_000_111]);

    $initData = launchData(overrides: ['auth_date' => (string) now()->subMinutes(61)->getTimestamp()]);

    $this->postJson(route('telegram.enter'), ['initData' => $initData])->assertUnauthorized();

    expect(auth()->check())->toBeFalse();
});

test('заблокированный аккаунт получает тот же отказ, что и неверные данные', function (): void {
    TelegramAccount::factory()
        ->for(User::factory()->create(['name' => 'Иван', 'consent_at' => now(), 'blocked_at' => now()]))
        ->create(['telegram_user_id' => 777_000_111]);

    $blocked = $this->postJson(route('telegram.enter'), ['initData' => launchData()]);
    $blocked->assertUnauthorized();

    expect(auth()->check())->toBeFalse();

    $forged = str_replace(search: '777000111', replace: '777000222', subject: launchData());
    $refused = $this->postJson(route('telegram.enter'), ['initData' => $forged]);

    expect($blocked->json())->toBe($refused->json())
        ->and($blocked->status())->toBe($refused->status());
});

test('неподключённый Telegram ведёт на вход по коду и ждёт его в сессии', function (): void {
    $this->postJson(route('telegram.enter'), ['initData' => launchData()])
        ->assertOk()
        ->assertJson(['redirect' => route('login')]);

    expect(auth()->check())->toBeFalse()
        ->and(session()->get(MiniAppSession::FLAG_KEY))->toBeTrue();
});

test('вход по коду в сеансе приложения подключает Telegram к вошедшему аккаунту', function (): void {
    Mail::fake();
    Queue::fake();

    $this->postJson(route('telegram.enter'), ['initData' => launchData()])->assertOk();

    Livewire::test(Login::class)
        ->set('email', 'ivan@iimba.local')
        ->call('requestCode')
        ->set('code', miniAppLoginCode())
        ->call('verifyCode')
        ->assertHasNoErrors();

    $account = User::query()->where(column: 'email', operator: '=', value: 'ivan@iimba.local')->firstOrFail();

    expect($account->telegramAccount)->not->toBeNull()
        ->and($account->telegramAccount?->telegram_user_id)->toBe(777_000_111)
        ->and(session()->has('telegram.mini_app_launch'))->toBeFalse();

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('подключение к вошедшему аккаунту снимает прежние подключения обеих сторон', function (): void {
    Queue::fake();

    // У этого Telegram был другой аккаунт, а у вошедшего — другой Telegram.
    // Подключение однозначно с обеих сторон, поэтому новое снимает оба прежних.
    $previousOwner = User::factory()->create();
    TelegramAccount::factory()->for($previousOwner)->create(['telegram_user_id' => 777_000_111]);

    $account = User::factory()->create();
    TelegramAccount::factory()->for($account)->create(['telegram_user_id' => 555_000_222]);

    app(LinkTelegramAccount::class)->handle(
        account: $account,
        identity: new TelegramIdentityData(telegramUserId: 777_000_111),
        confirmationText: 'Аккаунт подключён.',
    );

    expect($account->fresh()?->telegramAccount?->telegram_user_id)->toBe(777_000_111)
        ->and($previousOwner->fresh()?->telegramAccount)->toBeNull()
        ->and(TelegramAccount::query()->where(column: 'telegram_user_id', operator: '=', value: 555_000_222)->exists())->toBeFalse()
        ->and(TelegramAccount::query()->count())->toBe(1);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('шаг профиля предзаполняет имя из подключения', function (): void {
    $account = User::factory()->create(['name' => null, 'consent_at' => null]);
    TelegramAccount::factory()->for($account)->create([
        'telegram_user_id' => 777_000_111,
        'first_name' => 'Иван',
        'last_name' => 'Петров',
    ]);

    $this->postJson(route('telegram.enter'), ['initData' => launchData()])->assertOk();

    Livewire::test(Profile::class)->assertSet('name', 'Иван Петров');
});

test('вне сеанса приложения имя из подключения не подставляется', function (): void {
    $account = User::factory()->create(['name' => null, 'consent_at' => null]);
    TelegramAccount::factory()->for($account)->create(['first_name' => 'Иван', 'last_name' => 'Петров']);

    Livewire::actingAs($account)->test(Profile::class)->assertSet('name', '');
});

test('раскладка сеанса приложения отличается от раскладки сайта', function (): void {
    $account = User::factory()->create(['name' => 'Иван', 'consent_at' => now()]);

    $site = $this->actingAs($account)->get(route('app'));
    $site->assertOk()
        ->assertDontSee('telegram-web-app.js', escape: false)
        ->assertSee(route('legal.terms'), escape: false);

    TelegramAccount::factory()->for($account)->create(['telegram_user_id' => 777_000_111]);
    $this->postJson(route('telegram.enter'), ['initData' => launchData()])->assertOk();

    $this->get(route('app'))
        ->assertOk()
        ->assertSee('telegram-web-app.js', escape: false)
        ->assertSee(route('legal.terms'), escape: false)
        ->assertDontSee('<footer', escape: false)
        ->assertSee('--tg-safe-area-inset-bottom', escape: false);
});

<?php

declare(strict_types=1);

use App\Actions\Telegram\PollBotUpdates;
use App\Actions\Telegram\SendBotMessage;
use App\Enums\QueueName;
use App\Livewire\App\EditProfile;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Support\TelegramLinkTokens;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function (): void {
    Config::set('telegram.bot_token', '4242:test-bot-token');
    Config::set('telegram.bot_username', 'iimba_bot');
    Config::set('telegram.api_url', 'https://telegram.test');
    Config::set('telegram.proxy', 'http://proxy.test:4888');
    Config::set('telegram.poll_wait_seconds', 30);
    Config::set('telegram.link_token_lifetime_minutes', 15);
    Config::set('telegram.reply_cooldown_seconds', 10);

    Queue::fake();
});

/**
 * Аккаунт, прошедший шаг профиля: страница профиля закрыта для остальных.
 */
function profiledUser(): User
{
    return User::factory()->create(['name' => 'Иван', 'consent_at' => now()]);
}

/**
 * Обновление о запуске бота.
 *
 * @return array<string, mixed>
 */
function startUpdate(?string $token = null, int $telegramUserId = 777_000_111): array
{
    return [
        'update_id' => 1,
        'message' => [
            'message_id' => 1,
            'from' => [
                'id' => $telegramUserId,
                'first_name' => 'Иван',
                'last_name' => 'Петров',
                'username' => 'ivan',
            ],
            'chat' => ['id' => $telegramUserId, 'type' => 'private'],
            'text' => $token === null ? '/start' : '/start '.$token,
        ],
    ];
}

/**
 * Обновление о смене положения бота в личном чате.
 *
 * @return array<string, mixed>
 */
function membershipUpdate(string $status, int $telegramUserId = 777_000_111): array
{
    return [
        'update_id' => 2,
        'my_chat_member' => [
            'chat' => ['id' => $telegramUserId, 'type' => 'private'],
            'from' => ['id' => $telegramUserId, 'first_name' => 'Иван'],
            'new_chat_member' => ['status' => $status],
        ],
    ];
}

/**
 * То же обновление, но о групповом чате: Telegram шлёт его, когда бота
 * добавили в группу или убрали оттуда.
 *
 * @return array<string, mixed>
 */
function groupMembershipUpdate(string $status, int $telegramUserId = 777_000_111): array
{
    return [
        'update_id' => 3,
        'my_chat_member' => [
            'chat' => ['id' => -1_001_000_111, 'type' => 'supergroup'],
            'from' => ['id' => $telegramUserId, 'first_name' => 'Иван'],
            'new_chat_member' => ['status' => $status],
        ],
    ];
}

/**
 * Обновление, забранное опросом: ровно так оно и приходит к приложению.
 *
 * @param  array<string, mixed>  $update
 */
function deliver(array $update): void
{
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => [$update]])]);

    app(PollBotUpdates::class)->handle();
}

test('выдача токена гасит прежний токен аккаунта', function (): void {
    $account = profiledUser();
    $tokens = app(TelegramLinkTokens::class);

    $first = $tokens->issue($account->id);
    $second = $tokens->issue($account->id);

    expect($tokens->redeem($first))->toBeNull()
        ->and($tokens->redeem($second))->toBe($account->id);
});

test('страница профиля выдаёт ссылку на бота с токеном', function (): void {
    $account = profiledUser();

    $component = Livewire::actingAs($account)->test(EditProfile::class);
    $link = (string) $component->get('botLink');

    expect($link)->toStartWith('https://t.me/iimba_bot?start=');

    $token = str_replace(search: 'https://t.me/iimba_bot?start=', replace: '', subject: $link);

    expect(app(TelegramLinkTokens::class)->redeem($token))->toBe($account->id);
});

test('без заведённого бота карточки Telegram на странице профиля нет', function (): void {
    Config::set('telegram.bot_token', '');

    Livewire::actingAs(profiledUser())->test(EditProfile::class)
        ->assertSet('botLink', '')
        ->assertDontSee('Подключить Telegram');
});

test('запуск с действующим токеном подключает аккаунт и гасит токен', function (): void {
    $account = profiledUser();
    $token = app(TelegramLinkTokens::class)->issue($account->id);

    deliver(startUpdate($token));

    $account = $account->fresh() ?? $account;

    expect($account->telegramAccount?->telegram_user_id)->toBe(777_000_111)
        ->and($account->telegramAccount?->username)->toBe('ivan')
        ->and(app(TelegramLinkTokens::class)->redeem($token))->toBeNull();

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('запуск с просроченным токеном аккаунта не подключает', function (): void {
    $account = profiledUser();
    $token = app(TelegramLinkTokens::class)->issue($account->id);

    $this->travel(16)->minutes();

    deliver(startUpdate($token));

    expect($account->fresh()?->telegramAccount)->toBeNull()
        ->and(TelegramAccount::query()->count())->toBe(0);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('запуск с неизвестным токеном аккаунта не подключает', function (): void {
    deliver(startUpdate('никакого-такого-токена-нет'));

    expect(TelegramAccount::query()->count())->toBe(0);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('запуск по использованной ссылке здоровается, а не отчитывает', function (): void {
    $account = profiledUser();
    $token = app(TelegramLinkTokens::class)->issue($account->id);

    deliver(startUpdate($token));

    // Ссылка одноразовая, и обмен её уже погасил. Человек, открывший бота
    // по ней ещё раз, получает приветствие с кнопкой: отповедь на ровном
    // месте ему ничего не объясняет.
    test()->travel(11)->seconds();
    deliver(startUpdate($token));

    SendBotMessage::assertPushedOn(QueueName::Default->value, 2, function (
        SendBotMessage $action,
        array $parameters,
    ): bool {
        [, $text] = $parameters;

        return ! str_contains($text, 'больше не действует');
    });
});

test('подряд идущие обращения второго ответа не вызывают', function (): void {
    // Страховка от лавины: сбой доставки, из-за которого одно обращение
    // разбирается по кругу, не должен заваливать человека сообщениями.
    deliver(startUpdate());
    deliver(startUpdate());

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('придержанный паузой запуск ссылку не гасит', function (): void {
    $account = profiledUser();
    $token = app(TelegramLinkTokens::class)->issue($account->id);

    deliver(startUpdate());
    deliver(startUpdate($token));

    expect(TelegramAccount::query()->count())->toBe(0)
        ->and(app(TelegramLinkTokens::class)->redeem($token))->toBe($account->id);
});

test('запуск без токена аккаунта не подключает, но здоровается', function (): void {
    deliver(startUpdate());

    expect(TelegramAccount::query()->count())->toBe(0);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('блокировка бота помечает подключение молчащим', function (): void {
    $account = profiledUser();
    TelegramAccount::factory()->for($account)->create(['telegram_user_id' => 777_000_111]);

    deliver(membershipUpdate('kicked'));

    expect($account->fresh()?->telegramAccount?->isMuted())->toBeTrue()
        ->and($account->fresh()?->isTelegramMessageRecipient())->toBeFalse();
});

test('разблокировка бота снимает отметку молчания', function (): void {
    $account = profiledUser();
    TelegramAccount::factory()->for($account)->muted()->create(['telegram_user_id' => 777_000_111]);

    deliver(membershipUpdate('member'));

    expect($account->fresh()?->telegramAccount?->isMuted())->toBeFalse()
        ->and($account->fresh()?->isTelegramMessageRecipient())->toBeTrue();
});

test('обновление из группового чата отметку молчания не двигает', function (): void {
    $account = profiledUser();
    TelegramAccount::factory()->for($account)->create(['telegram_user_id' => 777_000_111]);

    deliver(groupMembershipUpdate('kicked'));

    expect($account->fresh()?->telegramAccount?->isMuted())->toBeFalse()
        ->and($account->fresh()?->isTelegramMessageRecipient())->toBeTrue();
});

test('обновление о чужом, ничего не подключавшем человеке ничего не меняет', function (): void {
    $account = profiledUser();
    TelegramAccount::factory()->for($account)->create(['telegram_user_id' => 777_000_111]);

    deliver(membershipUpdate(status: 'kicked', telegramUserId: 555_000_222));

    expect($account->fresh()?->telegramAccount?->isMuted())->toBeFalse();
});

test('отключение снимает подключение и гасит токен', function (): void {
    $account = profiledUser();
    TelegramAccount::factory()->for($account)->create(['telegram_user_id' => 777_000_111]);
    $token = app(TelegramLinkTokens::class)->issue($account->id);

    Livewire::actingAs($account)->test(EditProfile::class)
        ->call('disconnectTelegram')
        ->assertHasNoErrors();

    expect($account->fresh()?->telegramAccount)->toBeNull()
        ->and(app(TelegramLinkTokens::class)->redeem($token))->toBeNull();
});

test('страница профиля показывает подключение и предупреждает о заблокированном боте', function (): void {
    $account = profiledUser();
    TelegramAccount::factory()->for($account)->muted()->create([
        'telegram_user_id' => 777_000_111,
        'first_name' => 'Иван',
        'last_name' => 'Петров',
        'username' => 'ivan',
    ]);

    Livewire::actingAs($account)->test(EditProfile::class)
        ->assertSee('Иван Петров')
        ->assertSee('ivan')
        ->assertSee('сообщения не доходят')
        ->assertSet('botLink', '');
});

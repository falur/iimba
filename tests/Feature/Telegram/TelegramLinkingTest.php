<?php

declare(strict_types=1);

use App\Actions\Telegram\PollBotUpdates;
use App\Actions\Telegram\SendBotMessage;
use App\Enums\QueueName;
use App\Livewire\App\EditProfile;
use App\Models\TelegramAccount;
use App\Models\TelegramLinkToken;
use App\Models\User;
use App\Support\TelegramLinkTokens;
use Illuminate\Support\Facades\Cache;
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
function startUpdate(?string $token = null, int $telegramUserId = 777_000_111, int $updateId = 1): array
{
    return [
        'update_id' => $updateId,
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
 * Порция, забранная опросом: ровно так обновления и приходят к приложению.
 * Несколько обновлений передаются одним вызовом — подделка запроса правила
 * накапливает, и второй круг получил бы ответ первого.
 *
 * @param  array<string, mixed>  ...$updates
 */
function deliver(array ...$updates): void
{
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => $updates])]);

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

test('ссылка подключения переживает очистку кэша', function (): void {
    // Прежде код жил в кэше, и пропавшая запись молча ломала ссылку, которую
    // человек получил и отложил: живёт она месяц.
    $account = profiledUser();
    $token = app(TelegramLinkTokens::class)->issue($account->id);

    Cache::flush();

    expect(app(TelegramLinkTokens::class)->redeem($token))->toBe($account->id);
});

test('обмен код удаляет: по одной ссылке дважды не подключиться', function (): void {
    $account = profiledUser();
    $token = app(TelegramLinkTokens::class)->issue($account->id);

    expect(app(TelegramLinkTokens::class)->redeem($token))->toBe($account->id)
        ->and(TelegramLinkToken::query()->count())->toBe(0)
        ->and(app(TelegramLinkTokens::class)->redeem($token))->toBeNull();
});

test('просроченный код аккаунта не открывает и в базе не остаётся', function (): void {
    $account = profiledUser();
    $linkToken = TelegramLinkToken::factory()->for($account)->expired()->create();

    expect(app(TelegramLinkTokens::class)->redeem($linkToken->token))->toBeNull()
        ->and(TelegramLinkToken::query()->count())->toBe(0);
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

    // Ссылка одноразовая, и обмен её гасит первым же запуском. Человек,
    // открывший бота по ней ещё раз, получает приветствие с кнопкой:
    // отповедь на ровном месте ему ничего не объясняет.
    deliver(startUpdate($token), startUpdate(token: $token, updateId: 2));

    SendBotMessage::assertPushedOn(QueueName::Default->value, 2, function (
        SendBotMessage $action,
        array $parameters,
    ): bool {
        [, $text] = $parameters;

        return ! str_contains($text, 'больше не действует');
    });
});

test('повторная выдача того же обновления второго ответа не вызывает', function (): void {
    // Одно и то же обновление Telegram отдаёт, пока не получит подтверждения.
    // Второй строки по нему не появится, а значит, и второго ответа человеку.
    deliver(startUpdate());
    deliver(startUpdate());

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('два разных запуска подряд получают по ответу', function (): void {
    // Паузы между ответами одному человеку больше нет: от лавины прикрывает
    // уникальность номера обновления, и она точнее.
    deliver(startUpdate(), startUpdate(updateId: 2));

    SendBotMessage::assertPushedOn(QueueName::Default->value, 2);
});

test('запуск без токена ссылку не гасит', function (): void {
    $account = profiledUser();
    $token = app(TelegramLinkTokens::class)->issue($account->id);

    deliver(startUpdate(), startUpdate(token: $token, updateId: 2));

    expect($account->fresh()?->telegramAccount?->telegram_user_id)->toBe(777_000_111);
});

test('запуск с непомерно длинным словом аккаунта не подключает, но здоровается', function (): void {
    // Длиннее предела стартового параметра ссылки — значит, не код подключения,
    // а просто текст: человек получает то же приветствие с кнопкой.
    deliver(startUpdate(str_repeat(string: 'a', times: 300)));

    expect(TelegramAccount::query()->count())->toBe(0);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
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

<?php

declare(strict_types=1);

use App\Data\Telegram\BotMessageButtonData;
use App\Data\Telegram\BotMessageData;
use App\Enums\BotMessageOutcome;
use App\Enums\BotUpdateKind;
use App\Integrations\Contracts\MessengerProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Config::set('telegram.bot_token', '4242:test-bot-token');
    Config::set('telegram.api_url', 'https://telegram.test');
    Config::set('telegram.proxy', 'http://proxy.test:4888');
    Config::set('telegram.launch_data_lifetime_minutes', 60);

    Http::preventStrayRequests();
});

/**
 * Сообщение о готовой генерации с кнопкой открытия встроенного приложения.
 */
function botMessage(): BotMessageData
{
    return new BotMessageData(
        telegramUserId: 777_000_111,
        text: 'Изображение готово.',
        button: new BotMessageButtonData(label: 'Открыть', url: 'https://app.test/telegram?to=/app/images/1'),
    );
}

/**
 * Подписанные данные запуска встроенного приложения: ровно так их собирает
 * Telegram — поля по возрастанию имени, разделённые переводом строки,
 * и подпись ключом, выведенным из токена бота.
 *
 * @param  array<string, string>  $fields
 */
function signedLaunchData(array $fields, string $token = '4242:test-bot-token'): string
{
    ksort($fields);

    $checkString = implode("\n", array_map(
        static fn (string $key, string $value): string => $key.'='.$value,
        array_keys($fields),
        $fields,
    ));

    $secret = hash_hmac(algo: 'sha256', data: $token, key: 'WebAppData', binary: true);
    $fields['hash'] = hash_hmac(algo: 'sha256', data: $checkString, key: $secret);

    return http_build_query($fields);
}

/**
 * Поля данных запуска: свежая отметка времени и описание пользователя.
 *
 * @return array<string, string>
 */
function launchDataFields(): array
{
    return [
        'auth_date' => (string) now()->getTimestamp(),
        'query_id' => 'AAH-query',
        'user' => json_encode([
            'id' => 777_000_111,
            'first_name' => 'Иван',
            'last_name' => 'Петров',
            'username' => 'ivan',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
    ];
}

test('отправленное сообщение доходит до Telegram', function (): void {
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);

    $result = app(MessengerProvider::class)->sendMessage(botMessage());

    expect($result->outcome)->toBe(BotMessageOutcome::Sent)
        ->and($result->isSent())->toBeTrue();
});

test('запрос отправки несёт адрес личного чата, текст и кнопку открытия приложения', function (): void {
    Http::fake(['telegram.test/*' => Http::response(['ok' => true])]);

    app(MessengerProvider::class)->sendMessage(botMessage());

    Http::assertSent(function (Request $request): bool {
        $body = $request->data();
        $button = $body['reply_markup']['inline_keyboard'][0][0];

        return $request->url() === 'https://telegram.test/bot4242:test-bot-token/sendMessage'
            && $body['chat_id'] === 777_000_111
            && $body['text'] === 'Изображение готово.'
            && $button['text'] === 'Открыть'
            && $button['web_app']['url'] === 'https://app.test/telegram?to=/app/images/1';
    });
});

test('блокировка бота получателем отличается от прочих отказов', function (): void {
    Http::fake(['telegram.test/*' => Http::response([
        'ok' => false,
        'error_code' => 403,
        'description' => 'Forbidden: bot was blocked by the user',
    ], 403)]);

    $result = app(MessengerProvider::class)->sendMessage(botMessage());

    expect($result->outcome)->toBe(BotMessageOutcome::BotBlocked)
        ->and($result->isBotBlocked())->toBeTrue()
        ->and($result->outcome->shouldRetry())->toBeFalse();
});

test('не открытый с ботом чат тоже означает, что писать человеку нельзя', function (): void {
    Http::fake(['telegram.test/*' => Http::response([
        'ok' => false,
        'error_code' => 400,
        'description' => 'Bad Request: chat not found',
    ], 400)]);

    expect(app(MessengerProvider::class)->sendMessage(botMessage())->outcome)
        ->toBe(BotMessageOutcome::BotBlocked);
});

test('отказ Telegram повторяется, но подключение молчащим не делает', function (): void {
    Http::fake(['telegram.test/*' => Http::response([
        'ok' => false,
        'error_code' => 400,
        'description' => 'Bad Request: message text is empty',
    ], 400)]);

    $result = app(MessengerProvider::class)->sendMessage(botMessage());

    expect($result->outcome)->toBe(BotMessageOutcome::Refused)
        ->and($result->isBotBlocked())->toBeFalse()
        ->and($result->outcome->shouldRetry())->toBeTrue();
});

test('недоступность Telegram отличается от его отказа', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('Соединение не установлено'));

    $result = app(MessengerProvider::class)->sendMessage(botMessage());

    expect($result->outcome)->toBe(BotMessageOutcome::Unavailable)
        ->and($result->outcome->shouldRetry())->toBeTrue();
});

test('ошибка на стороне Telegram считается недоступностью', function (): void {
    Http::fake(['telegram.test/*' => Http::response(['ok' => false], 502)]);

    expect(app(MessengerProvider::class)->sendMessage(botMessage())->outcome)
        ->toBe(BotMessageOutcome::Unavailable);
});

test('без заданного прокси запрос к Telegram не уходит', function (): void {
    Config::set('telegram.proxy', '');
    Http::fake();

    expect(app(MessengerProvider::class)->sendMessage(botMessage())->outcome)
        ->toBe(BotMessageOutcome::Unavailable);

    Http::assertNothingSent();
});

test('в локальной разработке запрос к Telegram уходит и без прокси', function (): void {
    app()->detectEnvironment(fn (): string => 'local');
    Config::set('telegram.proxy', '');
    Http::fake(['telegram.test/*' => Http::response(['ok' => true])]);

    expect(app(MessengerProvider::class)->sendMessage(botMessage())->outcome)
        ->toBe(BotMessageOutcome::Sent);
});

test('без токена бота режим выключен: запрос не уходит', function (): void {
    Config::set('telegram.bot_token', '');
    Http::fake();

    expect(app(MessengerProvider::class)->sendMessage(botMessage())->outcome)
        ->toBe(BotMessageOutcome::Unavailable);

    Http::assertNothingSent();
});

test('верно подписанные данные запуска опознаются', function (): void {
    $launch = app(MessengerProvider::class)->verifyLaunchData(signedLaunchData(launchDataFields()));

    expect($launch)->not->toBeNull()
        ->and($launch->telegramUserId)->toBe(777_000_111)
        ->and($launch->firstName)->toBe('Иван')
        ->and($launch->lastName)->toBe('Петров')
        ->and($launch->username)->toBe('ivan');
});

test('стартовый параметр прямой ссылки приходит вместе с данными запуска', function (): void {
    $initData = signedLaunchData([...launchDataFields(), 'start_param' => 'images-1']);

    expect(app(MessengerProvider::class)->verifyLaunchData($initData)?->startParam)->toBe('images-1');
});

test('подделанная подпись данных запуска не проходит', function (): void {
    $initData = signedLaunchData(fields: launchDataFields(), token: '4242:чужой-токен');

    expect(app(MessengerProvider::class)->verifyLaunchData($initData))->toBeNull();
});

test('подменённое поле данных запуска не проходит', function (): void {
    $initData = signedLaunchData(launchDataFields());
    $forged = str_replace(search: '777000111', replace: '777000222', subject: $initData);

    expect($forged)->not->toBe($initData)
        ->and(app(MessengerProvider::class)->verifyLaunchData($forged))->toBeNull();
});

test('данные запуска без подписи не проходят', function (): void {
    expect(app(MessengerProvider::class)->verifyLaunchData(http_build_query(launchDataFields())))->toBeNull();
});

test('просроченные данные запуска не проходят', function (): void {
    $initData = signedLaunchData([
        ...launchDataFields(),
        'auth_date' => (string) now()->subMinutes(61)->getTimestamp(),
    ]);

    expect(app(MessengerProvider::class)->verifyLaunchData($initData))->toBeNull();
});

test('опрос называет Telegram отметку продолжения, ожидание и нужные обновления', function (): void {
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

    expect(app(MessengerProvider::class)->fetchUpdates(offset: 42, waitSeconds: 30))->not->toBeNull();

    Http::assertSent(function (Request $request): bool {
        $body = $request->data();

        return $request->url() === 'https://telegram.test/bot4242:test-bot-token/getUpdates'
            && $body['offset'] === 42
            && $body['timeout'] === 30
            && $body['allowed_updates'] === ['message', 'my_chat_member'];
    });
});

test('первый опрос идёт без отметки продолжения: Telegram отдаёт накопленное', function (): void {
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

    app(MessengerProvider::class)->fetchUpdates(offset: null, waitSeconds: 30);

    Http::assertSent(fn (Request $request): bool => ! array_key_exists('offset', $request->data()));
});

test('порция опроса разбирается, а наружу выходят все пришедшие обновления', function (): void {
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => [
        [
            'update_id' => 10,
            'message' => [
                'from' => ['id' => 777_000_111, 'first_name' => 'Иван'],
                'chat' => ['id' => 777_000_111, 'type' => 'private'],
                'text' => '/start токен-подключения',
            ],
        ],
        // Неинтересный вид: разбору не подлежит, но полученным считается.
        ['update_id' => 11, 'edited_message' => ['text' => 'правка']],
    ]])]);

    $updates = app(MessengerProvider::class)->fetchUpdates(offset: null, waitSeconds: 30);

    expect($updates?->updates)->toHaveCount(2)
        ->and($updates?->updates[0]->updateId)->toBe(10)
        ->and($updates?->updates[0]->update?->kind)->toBe(BotUpdateKind::Start)
        ->and($updates?->updates[0]->update?->startToken)->toBe('токен-подключения')
        ->and($updates?->updates[0]->update?->identity->telegramUserId)->toBe(777_000_111)
        // Тело выходит наружу ровно как пришло: больше его взять неоткуда.
        ->and($updates?->updates[0]->payload)->toContain('токен-подключения')
        ->and($updates?->updates[1]->updateId)->toBe(11)
        ->and($updates?->updates[1]->update)->toBeNull();
});

test('обновление без номера наружу не выходит: подтвердить его нечем', function (): void {
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => [
        ['message' => ['from' => ['id' => 777_000_111], 'chat' => ['type' => 'private'], 'text' => '/start']],
    ]])]);

    expect(app(MessengerProvider::class)->fetchUpdates(offset: null, waitSeconds: 30)?->updates)->toBe([]);
});

test('недоступность Telegram при опросе приходит пустым ответом', function (): void {
    Http::fake(['telegram.test/*' => fn (): never => throw new ConnectionException('proxy timeout')]);

    expect(app(MessengerProvider::class)->fetchUpdates(offset: null, waitSeconds: 30))->toBeNull();
});

test('снятие вебхука уходит отдельным обращением', function (): void {
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => true])]);

    expect(app(MessengerProvider::class)->removeWebhook()->isApplied)->toBeTrue();

    Http::assertSent(fn (Request $request): bool => $request->url()
        === 'https://telegram.test/bot4242:test-bot-token/deleteWebhook');
});

test('отказ Telegram в снятии вебхука приходит с причиной', function (): void {
    Http::fake(['telegram.test/*' => Http::response([
        'ok' => false,
        'description' => 'Unauthorized',
    ], 401)]);

    $result = app(MessengerProvider::class)->removeWebhook();

    expect($result->isApplied)->toBeFalse()
        ->and($result->description)->toBe('Unauthorized');
});

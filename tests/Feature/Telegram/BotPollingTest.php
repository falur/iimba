<?php

declare(strict_types=1);

use App\Actions\Telegram\PollBotUpdates;
use App\Actions\Telegram\SendBotMessage;
use App\Enums\QueueName;
use App\Models\TelegramAccount;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Config::set('telegram.bot_token', '4242:test-bot-token');
    Config::set('telegram.bot_username', 'iimba_bot');
    Config::set('telegram.api_url', 'https://telegram.test');
    Config::set('telegram.proxy', 'http://proxy.test:4888');
    Config::set('telegram.poll_wait_seconds', 30);

    Queue::fake();
});

/**
 * Тело ответа Telegram на опрос с одним обновлением о запуске бота.
 *
 * @return array<string, mixed>
 */
function pollBody(int $updateId = 7, int $telegramUserId = 777_000_111): array
{
    return ['ok' => true, 'result' => [[
        'update_id' => $updateId,
        'message' => [
            'from' => ['id' => $telegramUserId, 'first_name' => 'Иван'],
            'chat' => ['id' => $telegramUserId, 'type' => 'private'],
            'text' => '/start',
        ],
    ]]];
}

/**
 * Ответ Telegram на опрос с одним обновлением о запуске бота.
 */
function pollResponse(int $updateId = 7, int $telegramUserId = 777_000_111): void
{
    Http::fake(['telegram.test/*' => Http::response(pollBody($updateId, $telegramUserId))]);
}

test('круг опроса запоминает отметку продолжения, и следующий начинается с неё', function (): void {
    pollResponse(updateId: 7);

    app(PollBotUpdates::class)->handle();
    app(PollBotUpdates::class)->handle();

    Http::assertSent(fn (Request $request): bool => ! array_key_exists('offset', $request->data()));
    Http::assertSent(fn (Request $request): bool => ($request->data()['offset'] ?? null) === 8);
});

test('недоступность Telegram отметку продолжения не двигает', function (): void {
    Http::fake(['telegram.test/*' => Http::sequence()
        ->push(pollBody(updateId: 7))
        ->push(status: 502)
        ->push(pollBody(updateId: 7))]);

    expect(app(PollBotUpdates::class)->handle())->toBeTrue()
        ->and(app(PollBotUpdates::class)->handle())->toBeFalse()
        ->and(app(PollBotUpdates::class)->handle())->toBeTrue();

    // Неудачный круг отметку не сдвинул: третий запрос ушёл с тем же номером,
    // что и второй, — обновление не потеряно.
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => ($request->data()['offset'] ?? null) === 8);
});

test('команда одного круга снимает вебхук: иначе Telegram обновлений не отдаст', function (): void {
    pollResponse();

    $this->artisan('telegram:poll', ['--once' => true])->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request->url()
        === 'https://telegram.test/bot4242:test-bot-token/deleteWebhook');
});

test('обновление, забранное опросом, доходит до разбора', function (): void {
    pollResponse();

    app(PollBotUpdates::class)->handle();

    // Запуск без токена подключения аккаунта не заводит, но обновление разобрано:
    // приветствие уходит очередью.
    expect(TelegramAccount::query()->count())->toBe(0);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('отметка продолжения читается и строкой: так её отдаёт Redis', function (): void {
    // Хранилище Redis возвращает числовые значения в их строковом виде. Строгая
    // проверка на целое отбросила бы отметку, и Telegram отдавал бы одну и ту же
    // порцию снова и снова.
    Cache::put('telegram:bot:updates-offset', '8');
    pollResponse(updateId: 9);

    app(PollBotUpdates::class)->handle();

    Http::assertSent(fn (Request $request): bool => ($request->data()['offset'] ?? null) === 8);
});

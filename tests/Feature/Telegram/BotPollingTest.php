<?php

declare(strict_types=1);

use App\Actions\Telegram\PollBotUpdates;
use App\Actions\Telegram\SendBotMessage;
use App\Enums\QueueName;
use App\Models\TelegramAccount;
use App\Models\TelegramUpdate;
use Illuminate\Http\Client\Request;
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

test('первый круг идёт без подтверждения, а следующий — с номером из таблицы', function (): void {
    pollResponse(updateId: 7);

    app(PollBotUpdates::class)->handle();
    app(PollBotUpdates::class)->handle();

    Http::assertSent(fn (Request $request): bool => ! array_key_exists('offset', $request->data()));
    Http::assertSent(fn (Request $request): bool => ($request->data()['offset'] ?? null) === 8);
});

test('повторно пришедшее обновление не создаёт второй строки и не порождает второго ответа', function (): void {
    // Защита от повтора — уникальность номера, а не проверка в коде: Telegram
    // отдаёт одно и то же обновление сколько угодно раз, пока не получит
    // подтверждения.
    pollResponse(updateId: 7);

    app(PollBotUpdates::class)->handle();
    app(PollBotUpdates::class)->handle();

    expect(TelegramUpdate::query()->count())->toBe(1);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('строка, оставшаяся неразобранной, разбирается следующим кругом', function (): void {
    // Остановка службы посреди пачки оставляет строку без отметки разбора.
    // Telegram о ней больше не спрашивают: работа доводится по своей базе.
    $update = TelegramUpdate::factory()->create([
        'update_id' => 5,
        'telegram_user_id' => 777_000_111,
    ]);

    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

    app(PollBotUpdates::class)->handle();

    expect($update->fresh()?->isProcessed())->toBeTrue();

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('ненужный вид обновления записывается, сразу помечается разобранным и двигает подтверждение', function (): void {
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => [
        ['update_id' => 12, 'edited_message' => ['text' => 'правка']],
    ]])]);

    app(PollBotUpdates::class)->handle();
    app(PollBotUpdates::class)->handle();

    $update = TelegramUpdate::query()->sole();

    expect($update->kind)->toBeNull()
        ->and($update->isProcessed())->toBeTrue();

    Http::assertSent(fn (Request $request): bool => ($request->data()['offset'] ?? null) === 13);

    SendBotMessage::assertNotPushed();
});

test('длинное слово после «/start» круг опроса не роняет', function (): void {
    // Стартовый параметр ссылки Telegram ограничивает 64 знаками, а текст
    // сообщения — нет: человек вправе написать боту «/start» и сколько угодно
    // слов следом. Кодом подключения такой текст быть не может, а колонку
    // своей длины переполнил бы.
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => [[
        'update_id' => 7,
        'message' => [
            'from' => ['id' => 777_000_111, 'first_name' => 'Иван'],
            'chat' => ['id' => 777_000_111, 'type' => 'private'],
            'text' => '/start '.str_repeat(string: 'a', times: 300),
        ],
    ]]])]);

    app(PollBotUpdates::class)->handle();
    app(PollBotUpdates::class)->handle();

    $update = TelegramUpdate::query()->sole();

    expect($update->start_token)->toBeNull()
        ->and($update->isProcessed())->toBeTrue();

    Http::assertSent(fn (Request $request): bool => ($request->data()['offset'] ?? null) === 8);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
});

test('недоступность Telegram подтверждения не двигает и строк не теряет', function (): void {
    Http::fake(['telegram.test/*' => Http::sequence()
        ->push(pollBody(updateId: 7))
        ->push(status: 502)
        ->push(pollBody(updateId: 7))]);

    expect(app(PollBotUpdates::class)->handle())->toBeTrue()
        ->and(app(PollBotUpdates::class)->handle())->toBeFalse()
        ->and(app(PollBotUpdates::class)->handle())->toBeTrue();

    // Неудачный круг подтверждения не сдвинул: третий запрос ушёл с тем же
    // номером, что и второй, — обновление не потеряно и не удвоено.
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => ($request->data()['offset'] ?? null) === 8);

    expect(TelegramUpdate::query()->count())->toBe(1);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1);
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

test('тело обновления сохраняется ровно как пришло', function (): void {
    // Тело нужно для разбора происшествий постфактум: в журнал оно не идёт,
    // а больше взять его неоткуда.
    pollResponse(updateId: 7);

    app(PollBotUpdates::class)->handle();

    expect(TelegramUpdate::query()->sole()->payload)
        ->toBe(json_encode(value: pollBody(updateId: 7)['result'][0], flags: JSON_UNESCAPED_UNICODE));
});

<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    Config::set('telegram.bot_token', '4242:test-bot-token');
    Config::set('telegram.webhook_secret', 'webhook-secret');
    Config::set('telegram.api_url', 'https://telegram.test');
    Config::set('telegram.proxy', 'http://proxy.test:4888');
    // Адрес приложения команда берёт у генератора ссылок: своего запроса
    // у консоли нет, и в рабочем окружении корень приходит из `app.url`.
    URL::forceRootUrl('https://app.test');
    URL::forceScheme('https');

    Http::preventStrayRequests();
});

test('команда регистрирует у Telegram адрес обновлений приложения', function (): void {
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => true])]);

    $this->artisan('telegram:webhook')->assertSuccessful();

    Http::assertSent(function (Request $request): bool {
        $body = $request->data();

        return $request->url() === 'https://telegram.test/bot4242:test-bot-token/setWebhook'
            && $body['url'] === 'https://app.test/telegram/webhook';
    });
});

test('команда с флагом снимает регистрацию', function (): void {
    Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => true])]);

    $this->artisan('telegram:webhook', ['--remove' => true])->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request->url()
        === 'https://telegram.test/bot4242:test-bot-token/deleteWebhook');
});

test('отказ Telegram возвращает команде код ошибки', function (): void {
    Http::fake(['telegram.test/*' => Http::response([
        'ok' => false,
        'description' => 'Bad Request: bad webhook: HTTPS url must be provided',
    ], 400)]);

    $this->artisan('telegram:webhook')->assertFailed();
});

test('без токена бота команда ничего не регистрирует', function (): void {
    Config::set('telegram.bot_token', '');
    Http::fake();

    $this->artisan('telegram:webhook')->assertFailed();

    Http::assertNothingSent();
});

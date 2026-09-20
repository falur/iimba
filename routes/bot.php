<?php

declare(strict_types=1);

use App\Http\Controllers\Telegram\BotWebhookController;
use App\Http\Middleware\VerifyTelegramWebhookSecret;
use Illuminate\Support\Facades\Route;

// Вебхук бота регистрируется вне группы `web`, как и точка MCP: сессия, CSRF
// и middleware пользовательской части к нему не применяются — обращается сюда
// не браузер, а сам Telegram. Подлинность подтверждает секретный заголовок,
// который приложение задало при регистрации адреса, частоту обращений —
// штатное ограничение маршрута.
//
// Путь берётся из настройки: её же называет Telegram команда `telegram:webhook`,
// и разъехаться зарегистрированное с принимаемым не должно.
Route::post(uri: config()->string('telegram.webhook_path'), action: BotWebhookController::class)
    ->middleware(['throttle:telegram-webhook', VerifyTelegramWebhookSecret::class])
    ->name('telegram.webhook');

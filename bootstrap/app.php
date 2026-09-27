<?php

declare(strict_types=1);

use App\Http\Middleware\ApplySeo;
use App\Http\Middleware\RequireCompleteProfile;
use App\Http\Middleware\TerminateBlockedSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: static function (): void {
            require __DIR__.'/../routes/seo.php';
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(ApplySeo::class);

        // За обратным прокси приложению нужны настоящий адрес клиента и схема запроса:
        // по адресу считается предел кодов входа с одного источника, по схеме собираются
        // ссылки и переадресации. Заголовку имени узла не верим — домен задаёт APP_URL.
        // Сам список доверенных адресов приходит настройкой `trustedproxy.proxies`.
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Пользовательская часть: заблокированный теряет доступ сразу, а до заполнения
        // профиля разделы закрыты. Панель Filament эти middleware не использует —
        // блокировка там проверяется при входе в панель.
        $middleware->web(append: [
            TerminateBlockedSession::class,
            RequireCompleteProfile::class,
        ]);

        // Уведомление о платеже приходит от провайдера, а не из браузера:
        // токена сессии у него нет и быть не может. Подлинность источника
        // проверяет VerifyYooKassaNotificationSource по перечню сетей провайдера.
        $middleware->validateCsrfTokens(except: ['payments/yookassa/notification']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

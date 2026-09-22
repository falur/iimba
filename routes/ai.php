<?php

declare(strict_types=1);

use App\Http\Middleware\VerifyArticlesMcpToken;
use App\Mcp\Servers\ArticlesServer;
use Laravel\Mcp\Facades\Mcp;

// Точка MCP регистрируется вне группы `web`: сессия, CSRF и middleware
// пользовательской части к ней не применяются — обращается сюда не браузер,
// а AI-клиент владельца. Подлинность проверяет токен, частоту обращений —
// штатное ограничение маршрута.
Mcp::web(route: '/mcp/articles', serverClass: ArticlesServer::class)
    ->middleware([
        'throttle:mcp',
        VerifyArticlesMcpToken::class,
    ])
    ->name('mcp.articles');

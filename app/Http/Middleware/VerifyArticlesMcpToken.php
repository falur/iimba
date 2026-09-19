<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Config\Repository as Config;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Точка MCP — второе входящее обращение извне. Обращается к ней AI-клиент
 * владельца с произвольного адреса, поэтому подлинность проверяется токеном,
 * а не перечнем сетей, как у уведомления платёжного сервиса.
 *
 * Пустой токен в настройках закрывает точку для всех: незаполненная настройка
 * не должна открывать вход.
 */
final class VerifyArticlesMcpToken
{
    public function __construct(
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = $this->config->string('articles.mcp_token');
        $presented = (string) $request->bearerToken();

        if ($expected !== '' && hash_equals(known_string: $expected, user_string: $presented)) {
            return $next($request);
        }

        // Отказ по токену указывает либо на перебор, либо на неверно настроенного
        // клиента. Ни токен, ни предъявленное значение заголовка в журнал не идут.
        $this->logger->warning(message: 'Обращение к точке MCP отклонено: токен не подошёл.', context: [
            'request_source' => $request->ip(),
            'request_path' => $request->path(),
        ]);

        abort(401);
    }
}

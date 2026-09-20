<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Config\Repository as Config;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Вебхук телеграм-бота — третье входящее обращение извне. Подписи у обновления
 * нет, а перечня сетей Telegram у приложения нет и быть не может, поэтому
 * подлинность подтверждает секретный заголовок: его значение приложение задаёт
 * само при регистрации адреса вебхука, и знать его может только Telegram.
 *
 * Пустой секрет закрывает маршрут для всех: незаполненная настройка не должна
 * открывать вход.
 */
final class VerifyTelegramWebhookSecret
{
    /** Заголовок, которым Telegram предъявляет секрет вебхука. */
    public const string HEADER = 'X-Telegram-Bot-Api-Secret-Token';

    public function __construct(
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = $this->config->string('telegram.webhook_secret');
        $presented = (string) $request->header(key: self::HEADER, default: '');

        if ($expected !== '' && hash_equals(known_string: $expected, user_string: $presented)) {
            return $next($request);
        }

        // Отказ указывает либо на перебор, либо на неверно настроенный вебхук.
        // Ни секрет, ни предъявленное значение заголовка в журнал не идут.
        $this->logger->warning(message: 'Обращение к вебхуку бота отклонено: секретный заголовок не подошёл.', context: [
            'request_source' => $request->ip(),
        ]);

        abort(401);
    }
}

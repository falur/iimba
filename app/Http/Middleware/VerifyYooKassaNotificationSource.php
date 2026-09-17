<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Config\Repository as Config;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Единственная проверка подлинности уведомления о платеже — адрес источника:
 * ЮKassa свои уведомления не подписывает. Перечень её сетей опубликован
 * провайдером и живёт в настройках. Обращение из чужой сети до приложения
 * не доходит, поэтому телу уведомления верить не приходится вовсе.
 */
final class VerifyYooKassaNotificationSource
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
        $source = $request->ip();

        if ($source !== null && IpUtils::checkIp(requestIp: $source, ips: $this->networks())) {
            return $next($request);
        }

        $this->logger->warning(message: 'Уведомление о платеже пришло с адреса вне сетей провайдера.', context: [
            'request_source' => $source,
        ]);

        abort(403);
    }

    /**
     * Сети, из которых принимаются уведомления.
     *
     * @return array<int, string>
     */
    private function networks(): array
    {
        $networks = [];

        foreach ($this->config->array('yookassa.notification_networks') as $network) {
            if (is_string($network)) {
                $networks[] = $network;
            }
        }

        return $networks;
    }
}

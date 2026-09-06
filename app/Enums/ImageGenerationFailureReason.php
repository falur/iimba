<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Почему генерация не дошла до результата. Причина сохраняется в записи
 * и показывается пользователю понятной формулировкой; во всех случаях
 * удержание возвращается целиком.
 */
enum ImageGenerationFailureReason: string
{
    /** Соединение с прокси не установлено: единственный выход к провайдеру недоступен. */
    case ProxyUnavailable = 'proxy_unavailable';

    /** Провайдер не ответил за отведённое время запроса. */
    case Timeout = 'timeout';

    /** Провайдер отказал в постановке в очередь или сообщил об ошибке выполнения. */
    case ProviderError = 'provider_error';

    /** Готовый результат не скачался. */
    case DownloadFailed = 'download_failed';

    /** Генерация не завершилась за срок жизни удержания. */
    case HoldExpired = 'hold_expired';

    /**
     * Формулировка причины для пользователя.
     */
    public function label(): string
    {
        return match ($this) {
            self::ProxyUnavailable => 'Сервис генерации временно недоступен',
            self::Timeout => 'Провайдер не ответил вовремя',
            self::ProviderError => 'Провайдер не выполнил генерацию',
            self::DownloadFailed => 'Результат не удалось сохранить',
            self::HoldExpired => 'Генерация не завершилась за отведённое время',
        };
    }
}

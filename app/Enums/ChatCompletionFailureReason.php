<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Почему потоковое дополнение не дошло до конца. Заполняется только у неудачного
 * результата и нужна журналу: пользователю показывается общий отказ.
 */
enum ChatCompletionFailureReason: string
{
    /** Соединение с прокси не установлено: единственный выход к провайдеру недоступен. */
    case ProxyUnavailable = 'proxy_unavailable';

    /** Провайдер не ответил за отведённое время. */
    case Timeout = 'timeout';

    /** Провайдер ответил ошибкой до начала потока. */
    case ProviderError = 'provider_error';

    /** Ошибка пришла событием внутри уже начавшегося потока. */
    case StreamError = 'stream_error';
}

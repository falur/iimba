<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Исходный файл режима, которому он нужен: тип и содержимое. Ни имени файла,
 * ни адреса хранилища здесь нет — наружу уходит только само содержимое,
 * и по нему провайдер не может опознать пользователя. Вид носителя различает
 * только тип: изображение и ролик слой интеграций несёт одинаково.
 */
final class MediaSourceFileData extends Data
{
    public function __construct(
        public string $mimeType,
        public string $contents,
    ) {}
}

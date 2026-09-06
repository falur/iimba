<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Исходное изображение режима изменения: тип и содержимое файла. Ни имени файла,
 * ни адреса хранилища здесь нет — наружу уходит только само содержимое,
 * и по нему провайдер не может опознать пользователя.
 */
final class MediaSourceImageData extends Data
{
    public function __construct(
        public string $mimeType,
        public string $contents,
    ) {}
}

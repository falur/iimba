<?php

declare(strict_types=1);

namespace App\Data\Audio;

use Spatie\LaravelData\Data;

/**
 * Дорожка разделённой записи в карточке административной части: имя, которым
 * её показывает приложение, и адрес файла.
 */
final class AudioTrackLinkData extends Data
{
    public function __construct(
        public string $name,
        public string $url,
    ) {}
}

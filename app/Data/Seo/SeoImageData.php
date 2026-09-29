<?php

declare(strict_types=1);

namespace App\Data\Seo;

use Spatie\LaravelData\Data;

final class SeoImageData extends Data
{
    public function __construct(
        public string $url,
        public string $mimeType,
        public int $width,
        public int $height,
        public string $alt,
    ) {}
}

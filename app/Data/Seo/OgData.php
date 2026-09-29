<?php

declare(strict_types=1);

namespace App\Data\Seo;

use Spatie\LaravelData\Data;

final class OgData extends Data
{
    public function __construct(
        public string $title,
        public string $description,
        public string $type,
        public string $url,
        public string $siteName,
        public string $locale,
        public SeoImageData $image,
        public ?string $imageSecureUrl,
        public ?string $publishedAt = null,
        public ?string $modifiedAt = null,
    ) {}
}

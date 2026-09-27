<?php

declare(strict_types=1);

namespace App\Data\Seo;

use Spatie\LaravelData\Data;

final class SeoPageData extends Data
{
    public function __construct(
        public string $title,
        public string $description,
        public string $keywords,
        public string $robots,
        public ?string $canonicalUrl,
        public string $pageUrl,
        public string $type,
        public string $imageUrl,
        public string $imageAlt,
        public ?string $publishedTime = null,
        public ?string $modifiedTime = null,
        public string $imageMimeType = 'image/png',
        public int $imageWidth = 1200,
        public int $imageHeight = 630,
    ) {}
}

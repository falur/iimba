<?php

declare(strict_types=1);

namespace App\Data\Seo;

use Spatie\LaravelData\Data;

final class SeoData extends Data
{
    public function __construct(
        public string $title,
        public string $description,
        public string $keywords,
        public string $robots,
        public ?string $canonical,
        public ?OgData $og,
        public ?TwitterData $twitter,
    ) {}
}

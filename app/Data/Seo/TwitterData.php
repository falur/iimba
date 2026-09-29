<?php

declare(strict_types=1);

namespace App\Data\Seo;

use Spatie\LaravelData\Data;

final class TwitterData extends Data
{
    public function __construct(
        public string $card,
        public string $title,
        public string $description,
        public string $imageUrl,
        public string $imageAlt,
    ) {}
}

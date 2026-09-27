<?php

declare(strict_types=1);

namespace App\Data\Seo;

use Spatie\LaravelData\Data;

final class DirectionPageData extends Data
{
    public function __construct(
        public string $kind,
        public string $title,
        public string $summary,
        public string $icon,
        public string $lead,
        public string $capability,
        public string $limitation,
        public string $scenario,
        public string $firstStep,
        public string $secondStep,
        public string $thirdStep,
        public string $pricing,
        public string $firstQuestion,
        public string $firstAnswer,
        public string $secondQuestion,
        public string $secondAnswer,
        public string $ctaRoute,
        public string $seoDescription,
        public string $seoKeywords,
    ) {}
}

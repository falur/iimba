<?php

declare(strict_types=1);

namespace App\Data\Seo;

use Spatie\LaravelData\Data;

final class SeoAuditResultData extends Data
{
    /**
     * @param  array<int, string>  $errors
     * @param  array<int, string>  $warnings
     */
    public function __construct(
        public array $errors,
        public array $warnings,
    ) {}
}

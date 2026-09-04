<?php

declare(strict_types=1);

namespace App\Data\Auth;

use Spatie\LaravelData\Data;

/**
 * Заполнение профиля: имя и подтверждение обоих документов.
 * Согласие фиксируется одним моментом времени, поэтому здесь оно одно.
 */
final class ProfileData extends Data
{
    public function __construct(
        public string $name,
    ) {}
}

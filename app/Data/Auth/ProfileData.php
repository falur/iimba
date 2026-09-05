<?php

declare(strict_types=1);

namespace App\Data\Auth;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Заполнение профиля: имя и подтверждение обоих документов.
 * Согласие фиксируется одним моментом времени, поэтому здесь оно одно.
 */
final class ProfileData extends Data
{
    public function __construct(
        #[Required, StringType, Min(2), Max(255)]
        public string $name,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => 'имя',
        ];
    }
}

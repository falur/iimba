<?php

declare(strict_types=1);

namespace App\Data\Article;

use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Ссылка на записку: номер или адрес. Клиент называет то, что у него под рукой,
 * а поиск разбирает оба случая одинаково.
 */
final class ArticleReferenceData extends Data
{
    public function __construct(
        #[Nullable, IntegerType, Min(1)]
        public ?int $id,
        #[Nullable, StringType]
        public ?string $slug,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'id' => 'номер записки',
            'slug' => 'адрес записки',
        ];
    }
}

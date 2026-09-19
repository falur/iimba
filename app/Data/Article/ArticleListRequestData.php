<?php

declare(strict_types=1);

namespace App\Data\Article;

use App\Enums\ArticleState;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

/**
 * Запрос перечня записок: состояние и страница. Пустое состояние — все записки,
 * и черновики, и опубликованные.
 */
final class ArticleListRequestData extends Data
{
    public function __construct(
        #[Nullable]
        public ?ArticleState $state,
        #[Required, IntegerType, Min(1)]
        public int $page,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'state' => 'состояние',
            'page' => 'страница',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Состояние записки. Черновик от опубликованной отличает заполненность даты
 * публикации; наружу состояние уходит словом, а не признаком колонки.
 */
enum ArticleState: string
{
    case Draft = 'draft';

    case Published = 'published';

    /**
     * Название состояния для человека.
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Черновик',
            self::Published => 'Опубликована',
        };
    }
}

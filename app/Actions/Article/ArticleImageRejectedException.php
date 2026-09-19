<?php

declare(strict_types=1);

namespace App\Actions\Article;

use RuntimeException;

/**
 * Картинка не принята: недопустимый тип, превышение размера, непригодный адрес
 * или недоступный источник. Это ошибка ввода вызывающего, а не сбой системы,
 * поэтому она возвращается ему понятным текстом и в журнал не идёт.
 */
final class ArticleImageRejectedException extends RuntimeException
{
    public static function make(string $reason): self
    {
        return new self($reason);
    }
}

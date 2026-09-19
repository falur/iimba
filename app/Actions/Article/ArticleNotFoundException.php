<?php

declare(strict_types=1);

namespace App\Actions\Article;

use RuntimeException;

/**
 * Записка по названному номеру или адресу не найдена. Это ошибка ввода
 * вызывающего, а не сбой системы: она возвращается ему текстом и в журнал
 * не идёт.
 */
final class ArticleNotFoundException extends RuntimeException
{
    public static function make(): self
    {
        return new self('Записка не найдена: проверьте номер или адрес.');
    }

    public static function withoutReference(): self
    {
        return new self('Не указано, какую записку взять: нужен номер или адрес.');
    }
}

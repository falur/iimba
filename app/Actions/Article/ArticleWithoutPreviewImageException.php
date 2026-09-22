<?php

declare(strict_types=1);

namespace App\Actions\Article;

use RuntimeException;

/**
 * Записка сохраняется только с картинкой предпоказа: она видна в плитке
 * раздела и на странице записки, и без неё карточка получилась бы пустой.
 * Отказ одинаков для обеих точек входа — административной части и MCP.
 */
final class ArticleWithoutPreviewImageException extends RuntimeException
{
    public static function make(): self
    {
        return new self('Записка не сохраняется без картинки предпоказа.');
    }
}

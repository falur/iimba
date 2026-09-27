<?php

declare(strict_types=1);

namespace App\Data\Article;

use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Записка целиком: то, что сохраняет административная часть и инструменты MCP.
 * Изменение приходит тем же объектом — неизменённые поля вызывающий берёт
 * из самой записки, поэтому у сохранения одна форма ввода на обе точки входа.
 */
final class ArticleData extends Data
{
    public function __construct(
        #[Required, StringType, Max(255)]
        public string $title,
        #[Required, StringType, Max(500)]
        public string $previewText,
        #[Required, StringType]
        public string $body,
        #[Required, BooleanType]
        public bool $isPublished,
        /** Адрес, заданный вручную. `null` — адрес строится из заголовка. */
        #[Nullable, StringType, Max(255)]
        public ?string $slug,
        /** Путь новой картинки предпоказа во временном каталоге. `null` — оставить текущую. */
        #[Nullable, StringType, Max(255)]
        public ?string $previewImagePath,
        #[Nullable, StringType, Max(255)]
        public ?string $seoTitle = null,
        #[Nullable, StringType, Max(500)]
        public ?string $seoDescription = null,
        #[Nullable, StringType, Max(500)]
        public ?string $seoKeywords = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'title' => 'заголовок',
            'previewText' => 'текст предпоказа',
            'body' => 'полный текст',
            'isPublished' => 'признак публикации',
            'slug' => 'адрес',
            'previewImagePath' => 'картинка предпоказа',
            'seoTitle' => 'SEO-заголовок',
            'seoDescription' => 'SEO-описание',
            'seoKeywords' => 'SEO-фразы',
        ];
    }
}

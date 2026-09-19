<?php

declare(strict_types=1);

namespace App\Data\Article;

use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Откуда приходит картинка. Сервер MCP работает на стороне приложения и диск
 * клиента прочитать не может, поэтому локальный файл клиент передаёт
 * содержимым в base64, а лежащий в сети — адресом.
 */
final class ArticleImageSourceData extends Data
{
    public function __construct(
        #[Nullable, StringType]
        public ?string $url,
        #[Nullable, StringType]
        public ?string $contents,
        #[Nullable, StringType]
        public ?string $fileName,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'url' => 'адрес картинки',
            'contents' => 'содержимое картинки',
            'fileName' => 'имя файла',
        ];
    }
}

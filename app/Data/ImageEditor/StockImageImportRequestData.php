<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

/**
 * Запрос добавления картинки стока в галерею: идентификатор картинки
 * у источника. Адреса файла запрос не несёт — по нему скачивал бы кто угодно
 * что угодно; источник картинки находит сам.
 */
final class StockImageImportRequestData extends Data
{
    public function __construct(
        #[Required, IntegerType, Min(1)]
        public int $imageId,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'imageId' => 'идентификатор картинки',
        ];
    }
}

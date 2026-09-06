<?php

declare(strict_types=1);

namespace App\Data\Image;

use App\Enums\ImageParameter;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Выбранное пользователем значение параметра генерации. Хранится вместе
 * с генерацией: в деталях видно, с какими параметрами получен результат.
 */
final class ImageGenerationParameterData extends Data
{
    public function __construct(
        #[Required]
        public ImageParameter $name,
        #[Required, StringType]
        public string $value,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => 'параметр генерации',
            'value' => 'значение параметра',
        ];
    }
}

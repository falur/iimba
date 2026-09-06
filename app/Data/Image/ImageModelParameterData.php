<?php

declare(strict_types=1);

namespace App\Data\Image;

use App\Enums\ImageParameter;
use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

/**
 * Параметр генерации модели с допустимыми значениями. Значения берутся
 * из перечисления схемы входа модели у провайдера, поэтому пользователю
 * предлагается только то, что модель принимает.
 */
final class ImageModelParameterData extends Data
{
    /**
     * @param  array<int, string>  $values  допустимые значения параметра
     */
    public function __construct(
        #[Required]
        public ImageParameter $name,
        #[Required, ArrayType, Min(1)]
        public array $values,
    ) {}

    /**
     * Допустимо ли это значение параметра.
     */
    public function allows(string $value): bool
    {
        return in_array(needle: $value, haystack: $this->values, strict: true);
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => 'параметр генерации',
            'values' => 'допустимые значения параметра',
        ];
    }
}

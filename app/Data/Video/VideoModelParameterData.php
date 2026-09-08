<?php

declare(strict_types=1);

namespace App\Data\Video;

use App\Enums\MediaParameterForm;
use App\Enums\VideoParameter;
use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

/**
 * Параметр генерации модели видео с допустимыми значениями. Значения берутся
 * из схемы входа модели у провайдера, поэтому пользователю предлагается только
 * то, что модель принимает.
 *
 * Форма значения переносится из объявленного схемой типа: одну и ту же
 * длительность один эндпоинт ждёт строкой `"15"`, другой — числом 15,
 * и посланное не в той форме провайдер отклоняет.
 */
final class VideoModelParameterData extends Data
{
    /**
     * @param  array<int, string>  $values  допустимые значения параметра
     * @param  MediaParameterForm  $form  в какой форме значение уходит провайдеру
     */
    public function __construct(
        #[Required]
        public VideoParameter $name,
        #[Required, ArrayType, Min(1)]
        public array $values,
        public MediaParameterForm $form = MediaParameterForm::Text,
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
            'form' => 'форма значения',
        ];
    }
}

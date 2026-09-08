<?php

declare(strict_types=1);

namespace App\Data\Video;

use App\Enums\VideoParameter;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Выбранное пользователем значение параметра генерации видео. Хранится вместе
 * с генерацией: в деталях видно, с какими параметрами получен результат.
 */
final class VideoGenerationParameterData extends Data
{
    public function __construct(
        #[Required]
        public VideoParameter $name,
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

<?php

declare(strict_types=1);

namespace App\Data\Video;

use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\WithoutValidation;
use Spatie\LaravelData\Data;

/**
 * Ввод пользователя для запуска генерации видео: модель, промпт и выбранные
 * значения параметров. Исходным файлом режима, которому он нужен, бывает либо
 * загруженный файл, либо результат собственной готовой генерации: изображению —
 * генерация изображения, ролику — генерация видео.
 */
final class VideoGenerationRequestData extends Data
{
    /** Наибольший размер загружаемого исходного изображения, килобайт. */
    public const int MAX_SOURCE_IMAGE_KILOBYTES = 20480;

    /** Наибольший размер загружаемого исходного ролика, килобайт. */
    public const int MAX_SOURCE_VIDEO_KILOBYTES = 102400;

    /**
     * @param  array<int, VideoGenerationParameterData>  $parameters  выбранные значения параметров
     */
    public function __construct(
        #[Required, IntegerType]
        public int $videoModelId,
        #[Required, StringType, Max(4000)]
        public string $prompt,
        #[ArrayType]
        #[DataCollectionOf(VideoGenerationParameterData::class)]
        public array $parameters = [],
        #[WithoutValidation]
        public ?UploadedFile $sourceFile = null,
        #[Nullable, IntegerType]
        public ?int $sourceGenerationId = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'videoModelId' => 'модель',
            'prompt' => 'промпт',
            'parameters' => 'параметры генерации',
            'sourceFile' => 'исходный файл',
            'sourceGenerationId' => 'исходная генерация',
        ];
    }
}

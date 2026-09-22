<?php

declare(strict_types=1);

namespace App\Data\Audio;

use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Present;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\WithoutValidation;
use Spatie\LaravelData\Data;

/**
 * Ввод пользователя для запуска генерации аудио: модель, основной текст и то,
 * что модель принимает сверх него, — текст песни, голос и длительность.
 * Остальные параметры схемы уходят провайдеру со значениями по умолчанию,
 * и пользователь их не задаёт.
 *
 * У видов, начинающихся с готового файла, вход другой: текста может не быть
 * вовсе, а вместо него — загруженный файл либо выбранная из своей истории
 * генерация. Поэтому основной текст пустой строкой — допустимый ввод, а вид,
 * которому нужен файл, проверяет его наличие сам.
 */
final class AudioGenerationRequestData extends Data
{
    /** Наибольшая длина текста песни. */
    public const int MAX_LYRICS_CHARACTERS = 5000;

    public function __construct(
        #[Required, IntegerType]
        public int $audioModelId,
        #[Present, StringType]
        public string $prompt = '',
        #[Nullable, StringType, Max(self::MAX_LYRICS_CHARACTERS)]
        public ?string $lyrics = null,
        #[Nullable, IntegerType]
        public ?int $audioVoiceId = null,
        #[Nullable, IntegerType]
        public ?int $durationSeconds = null,
        #[WithoutValidation]
        public ?UploadedFile $sourceFile = null,
        #[Nullable, IntegerType]
        public ?int $sourceGenerationId = null,
        #[Nullable, IntegerType, Min(0)]
        public ?int $rangeStartSeconds = null,
        #[Nullable, IntegerType, Min(0)]
        public ?int $rangeEndSeconds = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'audioModelId' => 'модель',
            'prompt' => 'текст',
            'lyrics' => 'текст песни',
            'audioVoiceId' => 'голос',
            'durationSeconds' => 'длительность',
            'sourceFile' => 'исходный файл',
            'sourceGenerationId' => 'исходная генерация',
            'rangeStartSeconds' => 'первое число пары',
            'rangeEndSeconds' => 'второе число пары',
        ];
    }
}

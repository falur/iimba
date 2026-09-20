<?php

declare(strict_types=1);

namespace App\Data\Audio;

use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Ввод пользователя для запуска генерации аудио: модель, основной текст и то,
 * что модель принимает сверх него, — текст песни, голос и длительность.
 * Остальные параметры схемы уходят провайдеру со значениями по умолчанию,
 * и пользователь их не задаёт.
 */
final class AudioGenerationRequestData extends Data
{
    /**
     * Верхний предел длины текста на стороне приложения. Свой предел модель
     * объявляет схемой и он строже; этот бережёт запрос от текста, которого
     * не примет ни одна модель.
     */
    public const int MAX_PROMPT_CHARACTERS = 20000;

    /** Наибольшая длина текста песни. */
    public const int MAX_LYRICS_CHARACTERS = 5000;

    public function __construct(
        #[Required, IntegerType]
        public int $audioModelId,
        #[Required, StringType, Max(self::MAX_PROMPT_CHARACTERS)]
        public string $prompt,
        #[Nullable, StringType, Max(self::MAX_LYRICS_CHARACTERS)]
        public ?string $lyrics = null,
        #[Nullable, IntegerType]
        public ?int $audioVoiceId = null,
        #[Nullable, IntegerType]
        public ?int $durationSeconds = null,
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
        ];
    }
}

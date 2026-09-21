<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Вид аудио-генерации. Категория провайдера озвучку, музыку, звуковые
 * эффекты и расшифровку не различает — она у всех одна, — поэтому вид
 * задаётся перечнем приложения и хранится свойством записи каталога.
 */
enum AudioKind: string
{
    /** Озвучка введённого текста выбранным голосом. */
    case Speech = 'speech';

    /** Музыкальный трек по описанию звучания и, у части моделей, тексту песни. */
    case Music = 'music';

    /** Короткий звуковой эффект по описанию. */
    case SoundEffect = 'sound_effect';

    /** Расшифровка загруженной записи в текст. */
    case Transcription = 'transcription';

    /**
     * Название вида для интерфейса.
     */
    public function label(): string
    {
        return match ($this) {
            self::Speech => 'Озвучка',
            self::Music => 'Музыка',
            self::SoundEffect => 'Эффекты',
            self::Transcription => 'Расшифровка',
        };
    }

    /**
     * Подпись поля основного текста: у озвучки это произносимый текст,
     * у музыки и эффектов — описание желаемого звучания. У расшифровки
     * поля текста нет вовсе.
     */
    public function promptLabel(): string
    {
        return match ($this) {
            self::Speech => 'Текст для озвучки',
            self::Music, self::SoundEffect => 'Описание звучания',
            self::Transcription => 'Запись для расшифровки',
        };
    }

    /**
     * Выбирается ли в этом виде голос. Голос есть только у озвучки:
     * музыку и эффекты модели поют и звучат сами, а расшифровка звука
     * не порождает.
     */
    public function usesVoice(): bool
    {
        return $this === self::Speech;
    }

    /**
     * Загружается ли в этом виде исходная запись.
     */
    public function usesSourceFile(): bool
    {
        return $this === self::Transcription;
    }

    /**
     * Приходит ли результат этого вида текстом, а не файлом.
     */
    public function hasTextResult(): bool
    {
        return $this === self::Transcription;
    }

    /**
     * Откуда вид берёт длительность для расчёта числа единиц: расшифровка —
     * из загруженной записи, остальные виды — из заказанной величины.
     */
    public function durationSource(): AudioDurationSource
    {
        return $this === self::Transcription
            ? AudioDurationSource::SourceFile
            : AudioDurationSource::Parameter;
    }
}

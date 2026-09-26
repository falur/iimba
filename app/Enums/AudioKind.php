<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Вид аудио-генерации. Категория провайдера озвучку, музыку, звуковые
 * эффекты, расшифровку и работу с готовым файлом не различает — она у всех
 * одна, — поэтому вид задаётся перечнем приложения и хранится свойством
 * записи каталога.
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

    /** Изменение готовой записи: переделка, продление, очистка, разделение. */
    case AudioEdit = 'audio_edit';

    /** Звуковая дорожка к загруженному ролику. */
    case VideoSound = 'video_sound';

    /**
     * Название вида для интерфейса.
     */
    public function label(): string
    {
        return match ($this) {
            self::Speech => 'Озвучка',
            self::Music => 'Музыка',
            self::SoundEffect => 'Эффекты',
            self::Transcription => 'Звук в текст',
            self::AudioEdit => 'Изменение аудио',
            self::VideoSound => 'Звук к видео',
        };
    }

    /**
     * Подпись поля основного текста: у озвучки это произносимый текст,
     * у музыки и эффектов — описание желаемого звучания. У расшифровки
     * поля текста нет вовсе, у изменения аудио его спрашивает не всякая
     * операция, а у звука к видео оно необязательно.
     */
    public function promptLabel(): string
    {
        return match ($this) {
            self::Speech => 'Текст для озвучки',
            self::Music, self::SoundEffect, self::AudioEdit => 'Описание звучания',
            self::Transcription => 'Запись для расшифровки',
            self::VideoSound => 'Подсказка к звуку',
        };
    }

    /**
     * Имя основного текста в сообщении об отказе. Отличается от подписи
     * поля только падежом: сообщение называет поле так, как оно подписано
     * в форме, — иначе из отказа «поле текст обязательно» не понять, что
     * правится «Описание звучания» или «Подсказка к звуку».
     */
    public function promptName(): string
    {
        return match ($this) {
            self::Speech => 'текст для озвучки',
            self::Music, self::SoundEffect, self::AudioEdit => 'описание звучания',
            self::Transcription => 'запись для расшифровки',
            self::VideoSound => 'подсказка к звуку',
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
     * Начинается ли вид с готового файла. Расшифровке, изменению аудио
     * и звуку к видео он нужен всегда; озвучке — только у моделей, говорящих
     * голосом с образца, и это свойство модели, а не вида.
     */
    public function usesSourceFile(): bool
    {
        return match ($this) {
            self::Transcription, self::AudioEdit, self::VideoSound => true,
            self::Speech, self::Music, self::SoundEffect => false,
        };
    }

    /**
     * Что вид принимает исходным файлом: изменение аудио и расшифровка —
     * запись, звук к видео — ролик. У озвучки готового файла в самом виде
     * нет: образец голоса нужен не всякой её модели, и объявляет его перечень
     * приложения.
     */
    public function defaultSourceFileKind(): ?AudioSourceFileKind
    {
        return match ($this) {
            self::Transcription, self::AudioEdit => AudioSourceFileKind::Audio,
            self::VideoSound => AudioSourceFileKind::Video,
            self::Speech, self::Music, self::SoundEffect => null,
        };
    }

    /**
     * Выбирается ли в этом виде операция над записью. Она есть только
     * у изменения аудио: остальные виды делают ровно одно.
     */
    public function usesOperation(): bool
    {
        return $this === self::AudioEdit;
    }

    /**
     * Приходит ли результат этого вида текстом, а не файлом.
     */
    public function hasTextResult(): bool
    {
        return $this === self::Transcription;
    }

    /**
     * Откуда вид берёт длительность для расчёта числа единиц: виды с готовым
     * файлом — из него самого, остальные — из заказанной величины. Озвучка
     * образцом голоса сюда не входит: её основная ступень считается по длине
     * текста, а подготовка — за сам снимок голоса, и длительность образца
     * в число единиц не входит ни у той, ни у другой.
     */
    public function durationSource(): AudioDurationSource
    {
        return $this->usesSourceFile()
            ? AudioDurationSource::SourceFile
            : AudioDurationSource::Parameter;
    }
}

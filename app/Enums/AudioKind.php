<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Вид аудио-генерации. Категория провайдера озвучку, музыку и звуковые
 * эффекты не различает — она у всех трёх одна, — поэтому вид задаётся
 * перечнем приложения и хранится свойством записи каталога.
 */
enum AudioKind: string
{
    /** Озвучка введённого текста выбранным голосом. */
    case Speech = 'speech';

    /** Музыкальный трек по описанию звучания и, у части моделей, тексту песни. */
    case Music = 'music';

    /** Короткий звуковой эффект по описанию. */
    case SoundEffect = 'sound_effect';

    /**
     * Название вида для интерфейса.
     */
    public function label(): string
    {
        return match ($this) {
            self::Speech => 'Озвучка',
            self::Music => 'Музыка',
            self::SoundEffect => 'Эффекты',
        };
    }

    /**
     * Подпись поля основного текста: у озвучки это произносимый текст,
     * у музыки и эффектов — описание желаемого звучания.
     */
    public function promptLabel(): string
    {
        return match ($this) {
            self::Speech => 'Текст для озвучки',
            self::Music, self::SoundEffect => 'Описание звучания',
        };
    }

    /**
     * Выбирается ли в этом виде голос. Голос есть только у озвучки:
     * музыку и эффекты модели поют и звучат сами.
     */
    public function usesVoice(): bool
    {
        return $this === self::Speech;
    }
}

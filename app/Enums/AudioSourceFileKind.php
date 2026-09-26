<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Что аудио-модель принимает исходным файлом: запись или ролик. Вид файла
 * объявлен перечнем приложения и хранится свойством записи каталога, потому
 * что схема провайдера на него не отвечает: часть моделей объявляет поля
 * и записи, и ролика сразу, а приложение шлёт им что-то одно.
 *
 * От вида файла зависят допустимые форматы загрузки и история, из которой
 * пользователю предлагается выбор готового файла.
 */
enum AudioSourceFileKind: string
{
    /** Запись: образец голоса, изменяемый трек. */
    case Audio = 'audio';

    /** Ролик, к которому подбирается звук. */
    case Video = 'video';

    /**
     * Название вида файла словами администратора.
     */
    public function label(): string
    {
        return match ($this) {
            self::Audio => 'запись',
            self::Video => 'ролик',
        };
    }

    /**
     * Название вида файла подписью поля формы.
     */
    public function title(): string
    {
        return match ($this) {
            self::Audio => 'Запись',
            self::Video => 'Ролик',
        };
    }

    /**
     * Расширения, принимаемые загрузкой. Те же, что у расшифровки речи
     * и у исходных роликов раздела видео: предел размера и способ передачи
     * у них общие.
     */
    public function uploadExtensions(): string
    {
        return match ($this) {
            self::Audio => 'mp3,wav,m4a,ogg',
            self::Video => 'mp4,webm',
        };
    }

    /**
     * Название вида файла в родительном падеже: «длительность записи»,
     * «длительность ролика».
     */
    public function genitive(): string
    {
        return match ($this) {
            self::Audio => 'записи',
            self::Video => 'ролика',
        };
    }

    /**
     * Принимаемые форматы перечислением для пользователя.
     */
    public function uploadFormats(): string
    {
        return match ($this) {
            self::Audio => 'mp3, wav, m4a или ogg',
            self::Video => 'mp4 или webm',
        };
    }

    /**
     * Расширения для атрибута выбора файла в браузере.
     */
    public function uploadAccept(): string
    {
        return '.'.str_replace(search: ',', replace: ',.', subject: $this->uploadExtensions());
    }

    /**
     * Берётся ли готовый файл из истории видео. Записи предлагаются
     * из истории аудио, ролики — из истории видео.
     */
    public function isVideo(): bool
    {
        return $this === self::Video;
    }
}

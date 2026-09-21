<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Каким полем модель провайдера принимает исходный файл: адресом изображения,
 * списком адресов изображений, адресом первого кадра, адресом ролика или
 * адресом записи. Форма поля читается из схемы входа модели и хранится
 * в каталоге: без неё запрос режима, которому нужен исходный файл, провайдер
 * не примет.
 */
enum MediaSourceFileField: string
{
    /** Одно изображение: поле `image_url`. */
    case ImageUrl = 'image_url';

    /** Список изображений: поле `image_urls`. */
    case ImageUrls = 'image_urls';

    /** Первый кадр ролика: поле `start_image_url`. Так изображение принимает часть видео-моделей. */
    case StartImageUrl = 'start_image_url';

    /** Один ролик: поле `video_url`. */
    case VideoUrl = 'video_url';

    /** Одна запись: поле `audio_url`. Им принимают запись модели расшифровки. */
    case AudioUrl = 'audio_url';

    /**
     * Принимает ли поле список адресов: тогда единственный файл уходит
     * списком из одного элемента.
     */
    public function isList(): bool
    {
        return $this === self::ImageUrls;
    }
}

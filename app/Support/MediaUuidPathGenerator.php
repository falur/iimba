<?php

declare(strict_types=1);

namespace App\Support;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;

/**
 * Путь файла в объектном хранилище строится по идентификатору записи медиатеки.
 * Он случайный, поэтому ссылка на файл не угадывается по номеру генерации,
 * а раздача идёт прямой постоянной ссылкой мимо приложения.
 */
final class MediaUuidPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        return $this->basePath($media).'/';
    }

    public function getPathForConversions(Media $media): string
    {
        return $this->basePath($media).'/conversions/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return $this->basePath($media).'/responsive-images/';
    }

    /**
     * Каталог файла: uuid записи медиатеки, который она получает при создании.
     */
    private function basePath(Media $media): string
    {
        return $media->uuid;
    }
}

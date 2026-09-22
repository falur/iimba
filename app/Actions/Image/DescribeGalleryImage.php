<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\GalleryImageData;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Запись медиатеки галереи в форме, пригодной для редактора: адрес самого
 * файла, адрес превью, стороны хранимой картинки, имя исходного файла и дата.
 * Проверок прав не делает: чья это запись, решает точка входа.
 */
final class DescribeGalleryImage
{
    use AsAction;

    public function handle(Media $media): GalleryImageData
    {
        return new GalleryImageData(
            id: $media->id,
            url: $media->getUrl(),
            previewUrl: $this->previewUrl($media),
            width: $this->side(media: $media, property: User::GALLERY_WIDTH_PROPERTY),
            height: $this->side(media: $media, property: User::GALLERY_HEIGHT_PROPERTY),
            fileName: $media->name,
            createdAt: $media->created_at?->toImmutable(),
        );
    }

    /**
     * Адрес превью для сетки. Конверсию делает очередь, поэтому сразу после
     * загрузки её ещё нет: до готовности превью сетка показывает сам хранимый
     * файл, а готовую конверсию подхватывает следующее чтение страницы.
     */
    private function previewUrl(Media $media): string
    {
        return $media->hasGeneratedConversion(User::GALLERY_PREVIEW_CONVERSION)
            ? $media->getUrl(User::GALLERY_PREVIEW_CONVERSION)
            : $media->getUrl();
    }

    /**
     * Сторона хранимой картинки, записанная загрузкой. Её нет у записи,
     * файл которой средствами PHP не прочитался: стороны возьмёт из самого
     * файла браузер.
     */
    private function side(Media $media, string $property): ?int
    {
        $value = $media->getCustomProperty($property);

        return is_int($value) && $value > 0 ? $value : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\GalleryImagePageData;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Страница галереи пользователя для вкладки «Файл». Постраничность курсорная:
 * галерея растёт сверху загруженными картинками, и номер страницы сдвигал бы
 * уже показанное. Со страницей приходят счётчик занятых мест и предел —
 * вкладка показывает их рядом с кнопкой загрузки.
 */
final class ListUserGalleryImages
{
    use AsAction;

    /** Сколько картинок галереи отдаётся одной страницей. */
    public const int PER_PAGE = 24;

    public function __construct(private readonly DescribeGalleryImage $describeGalleryImage) {}

    public function handle(User $user, ?string $cursor = null): GalleryImagePageData
    {
        $page = Media::query()
            ->where(column: 'model_type', operator: '=', value: $user->getMorphClass())
            ->where(column: 'model_id', operator: '=', value: $user->id)
            ->where(column: 'collection_name', operator: '=', value: User::GALLERY_COLLECTION)
            ->orderByDesc('id')
            ->cursorPaginate(perPage: self::PER_PAGE, cursor: $cursor);

        $images = [];

        foreach ($page->items() as $media) {
            $images[] = $this->describeGalleryImage->handle($media);
        }

        return new GalleryImagePageData(
            images: $images,
            nextCursor: $page->nextCursor()?->encode(),
            usedCount: $user->galleryImagesCount(),
            limit: User::MAX_GALLERY_IMAGES,
        );
    }
}

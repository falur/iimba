<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\GalleryImageOriginData;
use App\Data\ImageEditor\GalleryImageUploadResponseData;
use App\Data\Provider\StockImageFileData;
use App\Integrations\Contracts\StockImageProvider;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Добавление картинки стока в галерею пользователя. Место в галерее
 * проверяется до обращения наружу: ходить к источнику ради заведомого
 * отказа незачем. Дальше картинка живёт по правилам галереи наравне
 * с загруженной с устройства — тот же потолок стороны, то же место
 * в пределе, то же удаление.
 *
 * Адрес источника на холст не попадает никогда: постоянная ссылка на чужой
 * домен запрещена правилами стока, а картинка чужого домена лишила бы
 * редактор снимка холста.
 */
final class ImportStockImage
{
    use AsAction;

    public function __construct(
        private readonly StockImageProvider $stockImageProvider,
        private readonly StoreGalleryImage $storeGalleryImage,
    ) {}

    public function handle(User $user, int $imageId): GalleryImageUploadResponseData
    {
        $refusal = $this->storeGalleryImage->refusalWhenFull($user);

        if ($refusal instanceof GalleryImageUploadResponseData) {
            return $refusal;
        }

        $file = $this->stockImageProvider->downloadImage($imageId);

        if (! $file->isDownloaded) {
            return $this->refused(user: $user, file: $file);
        }

        return $this->storeGalleryImage->handle(
            user: $user,
            path: (string) $file->path,
            fileName: (string) $file->fileName,
            origin: new GalleryImageOriginData(
                pageUrl: (string) $file->pageUrl,
                authorName: (string) $file->authorName,
            ),
        );
    }

    /**
     * Отказ источника в форме ответа галереи: причина словами, занятые места
     * и предел. Ничего не создано, и повторить попытку можно тут же.
     */
    private function refused(User $user, StockImageFileData $file): GalleryImageUploadResponseData
    {
        return new GalleryImageUploadResponseData(
            isUploaded: false,
            image: null,
            refusalMessage: $file->failureReason?->label(),
            usedCount: $user->galleryImagesCount(),
            limit: User::MAX_GALLERY_IMAGES,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\Image\ImageSizeData;
use App\Data\ImageEditor\GalleryImageOriginData;
use App\Data\ImageEditor\GalleryImageUploadResponseData;
use App\Models\User;
use App\Support\ImageDownscaler;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Общий свод правил галереи: предел мест, уменьшение до потолка стороны,
 * сохранение записи и её описание. Через него проходит и картинка
 * с устройства, и картинка стока, поэтому правила у галереи одни, откуда
 * бы файл ни пришёл.
 *
 * Переданный файл переходит во владение операции: он уменьшается на месте,
 * уходит в хранилище медиатекой и с диска исчезает в любом исходе.
 */
final class StoreGalleryImage
{
    use AsAction;

    public function __construct(
        private readonly ImageDownscaler $imageDownscaler,
        private readonly DescribeGalleryImage $describeGalleryImage,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(
        User $user,
        string $path,
        string $fileName,
        ?GalleryImageOriginData $origin = null,
    ): GalleryImageUploadResponseData {
        $refusal = $this->refusalWhenFull($user);

        if ($refusal instanceof GalleryImageUploadResponseData) {
            @unlink($path);

            return $refusal;
        }

        $size = $this->imageDownscaler->downscale(path: $path, maxSide: User::GALLERY_MAX_SIDE);

        $media = $this->store(
            user: $user,
            path: $path,
            fileName: $fileName,
            size: $size,
            origin: $origin,
        );

        return new GalleryImageUploadResponseData(
            isUploaded: true,
            image: $this->describeGalleryImage->handle($media),
            refusalMessage: null,
            usedCount: $user->galleryImagesCount(),
            limit: User::MAX_GALLERY_IMAGES,
        );
    }

    /**
     * Готовый отказ, когда свободных мест в галерее нет, и `null`, когда они
     * есть. Отдельным методом потому, что место проверяется ещё до того, как
     * файл появится: за картинкой стока иначе пришлось бы ходить наружу
     * ради заведомого отказа.
     */
    public function refusalWhenFull(User $user): ?GalleryImageUploadResponseData
    {
        $usedCount = $user->galleryImagesCount();

        if ($usedCount < User::MAX_GALLERY_IMAGES) {
            return null;
        }

        return new GalleryImageUploadResponseData(
            isUploaded: false,
            image: null,
            refusalMessage: sprintf(
                'В галерее помещается %d картинок. Удалите ненужные, чтобы загрузить новую.',
                User::MAX_GALLERY_IMAGES,
            ),
            usedCount: $usedCount,
            limit: User::MAX_GALLERY_IMAGES,
        );
    }

    /**
     * Запись галереи с хранимой картинкой. Имя файла остаётся именем записи:
     * оно видно и на плитке вкладки, и в карточке пользователя. Происхождение
     * картинки, пришедшей не с устройства, сохраняется рядом с её сторонами.
     * Не сохранившийся в хранилище файл — сбой, на который нужна реакция:
     * операция не выполнена, и временная копия остаётся мусором.
     */
    private function store(
        User $user,
        string $path,
        string $fileName,
        ?ImageSizeData $size,
        ?GalleryImageOriginData $origin,
    ): Media {
        try {
            return $user->addMedia($path)
                ->usingName(pathinfo(path: $fileName, flags: PATHINFO_FILENAME))
                ->usingFileName($fileName)
                ->withCustomProperties([
                    User::GALLERY_WIDTH_PROPERTY => $size?->width,
                    User::GALLERY_HEIGHT_PROPERTY => $size?->height,
                    User::GALLERY_SOURCE_URL_PROPERTY => $origin?->pageUrl,
                    User::GALLERY_AUTHOR_PROPERTY => $origin?->authorName,
                ])
                ->toMediaCollection(User::GALLERY_COLLECTION);
        } catch (Throwable $exception) {
            @unlink($path);

            $this->logger->error(message: 'Картинка галереи не сохранена в объектном хранилище.', context: [
                'user_id' => $user->id,
            ]);

            throw $exception;
        }
    }
}

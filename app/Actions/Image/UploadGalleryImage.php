<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\Image\ImageSizeData;
use App\Data\ImageEditor\GalleryImageUploadResponseData;
use App\Models\User;
use App\Support\ImageDownscaler;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Загрузка картинки в галерею пользователя. Хранится и попадает в галерею
 * только уменьшенная копия: обе стороны приводятся к потолку с сохранением
 * пропорций и формата, оригинал дальше обработки не живёт.
 *
 * Предел числа картинок проверяется здесь: без свободного места загрузка
 * отказывает и ничего не создаёт. Формат и размер присланного файла
 * проверяет точка входа — это форма ввода, а не предусловие операции.
 */
final class UploadGalleryImage
{
    use AsAction;

    public function __construct(
        private readonly ImageDownscaler $imageDownscaler,
        private readonly DescribeGalleryImage $describeGalleryImage,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(User $user, UploadedFile $file): GalleryImageUploadResponseData
    {
        $usedCount = $user->galleryImagesCount();

        if ($usedCount >= User::MAX_GALLERY_IMAGES) {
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

        $path = $this->copyToTemporaryFile($file);
        $size = $this->imageDownscaler->downscale(path: $path, maxSide: User::GALLERY_MAX_SIDE);

        $media = $this->store(user: $user, path: $path, originalName: $file->getClientOriginalName(), size: $size);

        return new GalleryImageUploadResponseData(
            isUploaded: true,
            image: $this->describeGalleryImage->handle($media),
            refusalMessage: null,
            usedCount: $usedCount + 1,
            limit: User::MAX_GALLERY_IMAGES,
        );
    }

    /**
     * Копия загруженного файла во временном каталоге: уменьшение правит файл
     * на месте, а сам загруженный файл запроса трогать нельзя.
     */
    private function copyToTemporaryFile(UploadedFile $file): string
    {
        $source = $file->getRealPath();

        if ($source === false) {
            throw new RuntimeException('Загруженный файл недоступен для чтения.');
        }

        $path = sprintf(
            '%s/%s.%s',
            sys_get_temp_dir(),
            Str::uuid()->toString(),
            $file->guessExtension() ?? 'jpg',
        );

        if (! copy(from: $source, to: $path)) {
            throw new RuntimeException('Загруженный файл не скопирован во временный каталог.');
        }

        return $path;
    }

    /**
     * Запись галереи с хранимой картинкой. Имя исходного файла остаётся именем
     * записи: оно видно и на плитке вкладки, и в карточке пользователя.
     * Не сохранившийся в хранилище файл — сбой, на который нужна реакция:
     * операция не выполнена, и временная копия остаётся мусором.
     */
    private function store(User $user, string $path, string $originalName, ?ImageSizeData $size): Media
    {
        try {
            return $user->addMedia($path)
                ->usingName(pathinfo(path: $originalName, flags: PATHINFO_FILENAME))
                ->usingFileName($originalName)
                ->withCustomProperties([
                    User::GALLERY_WIDTH_PROPERTY => $size?->width,
                    User::GALLERY_HEIGHT_PROPERTY => $size?->height,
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

<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\GalleryImageUploadResponseData;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;

/**
 * Загрузка картинки с устройства в галерею пользователя. Своих правил
 * у неё нет: предел мест, уменьшение до потолка стороны и сохранение
 * записи ведёт общий свод правил галереи. Здесь остаётся только копия
 * загруженного файла — уменьшение правит файл на месте, а файл запроса
 * трогать нельзя.
 *
 * Формат и размер присланного файла проверяет точка входа — это форма
 * ввода, а не предусловие операции.
 */
final class UploadGalleryImage
{
    use AsAction;

    public function __construct(private readonly StoreGalleryImage $storeGalleryImage) {}

    public function handle(User $user, UploadedFile $file): GalleryImageUploadResponseData
    {
        $refusal = $this->storeGalleryImage->refusalWhenFull($user);

        if ($refusal instanceof GalleryImageUploadResponseData) {
            return $refusal;
        }

        return $this->storeGalleryImage->handle(
            user: $user,
            path: $this->copyToTemporaryFile($file),
            fileName: $file->getClientOriginalName(),
        );
    }

    /**
     * Копия загруженного файла во временном каталоге.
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
}

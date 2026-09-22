<?php

declare(strict_types=1);

namespace App\Actions\Image;

use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Удаление картинки из галереи пользователя. Уносит и запись, и файлы вместе
 * с превью, и оно окончательно: галерея не участвует в разборе списаний,
 * хранить её записи без файлов незачем.
 *
 * Чья это запись и лежит ли она в галерее, решает точка входа.
 */
final class DeleteGalleryImage
{
    use AsAction;

    public function handle(Media $media): void
    {
        $media->delete();
    }
}

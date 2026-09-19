<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\DeleteGalleryImage;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Удаление своей картинки из галереи. Маршрут принимает запись медиатеки,
 * поэтому проверки владельца ему мало: запись обязана и принадлежать
 * обратившемуся, и лежать в коллекции галереи — иначе тем же маршрутом
 * удалялся бы файл результата генерации. Не прошедшая проверку запись
 * отвечает 404 наравне с несуществующей.
 */
final class GalleryImageDeleteController extends Controller
{
    public function __invoke(
        Media $media,
        Guard $guard,
        DeleteGalleryImage $deleteGalleryImage,
    ): Response {
        $account = $this->account($guard);

        $isOwnGalleryImage = $media->collection_name === User::GALLERY_COLLECTION
            && $media->model_type === $account->getMorphClass()
            && (int) $media->model_id === $account->id;

        if (! $isOwnGalleryImage) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $deleteGalleryImage->handle($media);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}

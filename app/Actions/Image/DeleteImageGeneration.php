<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Models\ImageGeneration;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Удаление генерации пользователем. Из истории она исчезает, файлы удаляются
 * вместе со ссылками, а сама запись сохраняется: без неё нельзя разобрать
 * спорное списание, и администратору она остаётся видна.
 */
final class DeleteImageGeneration
{
    use AsAction;

    public function handle(ImageGeneration $generation): void
    {
        $generation->clearMediaCollection(ImageGeneration::SOURCE_COLLECTION);
        $generation->clearMediaCollection(ImageGeneration::RESULT_COLLECTION);

        $generation->delete();
    }
}

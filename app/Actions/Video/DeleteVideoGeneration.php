<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Models\VideoGeneration;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Удаление генерации пользователем. Из истории она исчезает, файлы удаляются
 * вместе со ссылками, а сама запись сохраняется: без неё нельзя разобрать
 * спорное списание, и администратору она остаётся видна.
 */
final class DeleteVideoGeneration
{
    use AsAction;

    public function handle(VideoGeneration $generation): void
    {
        $generation->clearMediaCollection(VideoGeneration::SOURCE_COLLECTION);
        $generation->clearMediaCollection(VideoGeneration::RESULT_COLLECTION);

        $generation->delete();
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Models\AudioGeneration;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Удаление генерации пользователем. Из истории она исчезает, файл удаляется
 * вместе со ссылкой, а сама запись сохраняется: без неё нельзя разобрать
 * спорное списание, и администратору она остаётся видна.
 */
final class DeleteAudioGeneration
{
    use AsAction;

    public function handle(AudioGeneration $generation): void
    {
        $generation->clearMediaCollection(AudioGeneration::RESULT_COLLECTION);

        $generation->delete();
    }
}

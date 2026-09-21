<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Models\AudioGeneration;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Удаление генерации пользователем. Из истории она исчезает, файлы удаляются
 * вместе со ссылками — и результат, и загруженная на расшифровку запись, —
 * а сама запись сохраняется: без неё нельзя разобрать спорное списание,
 * и администратору она остаётся видна. Расшифрованный текст лежит колонкой
 * самой записи и остаётся вместе с ней, как остальные её поля.
 */
final class DeleteAudioGeneration
{
    use AsAction;

    public function handle(AudioGeneration $generation): void
    {
        $generation->clearMediaCollection(AudioGeneration::RESULT_COLLECTION);
        $generation->clearMediaCollection(AudioGeneration::SOURCE_COLLECTION);

        $generation->delete();
    }
}

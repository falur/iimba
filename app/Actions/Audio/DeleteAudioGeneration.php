<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Models\AudioGeneration;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Удаление генерации пользователем. Из истории она исчезает, файлы удаляются
 * вместе со ссылками — и результат, и загруженная на расшифровку запись,
 * и дорожки разделённой записи, — а сама запись сохраняется: без неё нельзя
 * разобрать спорное списание, и администратору она остаётся видна.
 * Расшифрованный текст лежит колонкой самой записи и остаётся вместе с ней,
 * как остальные её поля.
 *
 * Коллекции перечисляет сама модель: запись удаляется мягко, а при мягком
 * удалении медиатека файлы не трогает, поэтому забытая в перечне коллекция
 * оставила бы файлы в хранилище с работающими ссылками.
 */
final class DeleteAudioGeneration
{
    use AsAction;

    public function handle(AudioGeneration $generation): void
    {
        foreach (AudioGeneration::MEDIA_COLLECTIONS as $collection) {
            $generation->clearMediaCollection($collection);
        }

        $generation->delete();
    }
}

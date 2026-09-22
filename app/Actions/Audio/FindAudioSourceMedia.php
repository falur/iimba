<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Enums\AudioSourceFileKind;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\User;
use App\Models\VideoGeneration;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Результат собственной готовой генерации, выбранный источником. Модели,
 * принимающей запись, годится готовая генерация аудио, модели, принимающей
 * ролик, — готовая генерация видео: другой вид носителя провайдер не примет.
 * Чужая, незавершённая и оставшаяся без файлов генерация источником
 * не служит.
 */
final class FindAudioSourceMedia
{
    use AsAction;

    public function handle(User $user, AudioModel $audioModel, ?int $sourceGenerationId): ?Media
    {
        $sourceFileKind = $audioModel->source_file_kind;

        if ($sourceGenerationId === null || ! $sourceFileKind instanceof AudioSourceFileKind) {
            return null;
        }

        if ($sourceFileKind->isVideo()) {
            $source = VideoGeneration::query()->find($sourceGenerationId);

            return $source instanceof VideoGeneration
                && $source->belongsToUser($user)
                && $source->isReusableAsSource()
                    ? $source->resultVideo()
                    : null;
        }

        $source = AudioGeneration::query()->find($sourceGenerationId);

        return $source instanceof AudioGeneration && $source->belongsToUser($user) && $source->hasResult()
            ? $source->resultAudio()
            : null;
    }
}

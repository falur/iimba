<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Models\ImageGeneration;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Models\VideoModel;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Результат собственной готовой генерации, выбранный источником. Оживлению
 * изображения годится генерация изображения, изменению видео — генерация
 * видео: другой вид носителя модель не примет. Чужая, незавершённая
 * и оставшаяся без файлов генерация источником не служит.
 */
final class FindVideoSourceMedia
{
    use AsAction;

    public function handle(User $user, VideoModel $videoModel, ?int $sourceGenerationId): ?Media
    {
        if ($sourceGenerationId === null || ! $videoModel->mode->requiresSourceFile()) {
            return null;
        }

        if ($videoModel->mode->requiresSourceVideo()) {
            $source = VideoGeneration::query()->find($sourceGenerationId);

            if (! $source instanceof VideoGeneration || ! $source->belongsToUser($user) || ! $source->isReusableAsSource()) {
                return null;
            }

            return $source->resultVideo();
        }

        $source = ImageGeneration::query()->find($sourceGenerationId);

        if (! $source instanceof ImageGeneration || ! $source->belongsToUser($user) || ! $source->isReusableAsSource()) {
            return null;
        }

        return $source->resultImages()->first();
    }
}

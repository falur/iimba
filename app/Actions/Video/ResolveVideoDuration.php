<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Data\Video\VideoGenerationParameterData;
use App\Enums\VideoParameter;
use App\Models\VideoGeneration;
use App\Models\VideoModel;
use App\Support\VideoDuration;
use App\Support\VideoDurationReader;
use Illuminate\Http\UploadedFile;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Заказанная длительность ролика в секундах. У моделей, предлагающих её
 * параметром, это выбранное значение; у остальных — длина исходного ролика,
 * прочитанная из загруженного файла или взятая из собственной прежней
 * генерации.
 *
 * Один и тот же расчёт нужен и форме, объявляющей цену, и запуску,
 * удерживающему её: разойдись они, пользователю показывалась бы одна сумма,
 * а удерживалась другая.
 */
final class ResolveVideoDuration
{
    use AsAction;

    public function __construct(private readonly VideoDurationReader $durationReader) {}

    /**
     * `null` — длительность взять неоткуда: цену такой генерации объявить
     * нельзя.
     *
     * @param  array<int, VideoGenerationParameterData>  $parameters  выбранные значения параметров
     * @param  UploadedFile|null  $sourceFile  загруженный исходный файл, если он есть
     * @param  Media|null  $sourceMedia  результат прежней генерации, выбранный источником
     */
    public function handle(
        VideoModel $videoModel,
        array $parameters,
        ?UploadedFile $sourceFile = null,
        ?Media $sourceMedia = null,
    ): ?int {
        if ($videoModel->parameter(VideoParameter::Duration) !== null) {
            foreach ($parameters as $parameter) {
                if ($parameter->name === VideoParameter::Duration) {
                    return VideoDuration::secondsOf($parameter->value);
                }
            }

            return null;
        }

        if (! $videoModel->mode->requiresSourceVideo()) {
            return null;
        }

        if ($sourceFile !== null) {
            return $this->durationReader->secondsOf($sourceFile->getRealPath());
        }

        $stored = $sourceMedia?->getCustomProperty(VideoGeneration::DURATION_PROPERTY);

        return is_int($stored) && $stored > 0 ? $stored : null;
    }
}

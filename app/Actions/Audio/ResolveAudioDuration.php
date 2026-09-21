<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Models\AudioModel;
use App\Support\MediaDurationReader;
use Illuminate\Http\UploadedFile;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Длительность в секундах, по которой считается число единиц тарификации.
 * У озвучки, музыки и эффектов это заказанная пользователем величина,
 * у расшифровки — длина самой загруженной записи, прочитанная из файла.
 *
 * Один и тот же расчёт нужен и форме, объявляющей цену, и запуску,
 * удерживающему её: разойдись они, пользователю показывалась бы одна сумма,
 * а удерживалась другая.
 */
final class ResolveAudioDuration
{
    use AsAction;

    public function __construct(private readonly MediaDurationReader $durationReader) {}

    /**
     * `null` — длительность взять неоткуда: цену такой генерации объявить
     * нельзя. У расшифровки это означает ещё и негодную запись: разобрать
     * её контейнер не удалось.
     *
     * @param  int|null  $durationSeconds  заказанная длительность, если модель её предлагает
     * @param  UploadedFile|null  $sourceFile  загруженная запись, если вид её принимает
     */
    public function handle(
        AudioModel $audioModel,
        ?int $durationSeconds = null,
        ?UploadedFile $sourceFile = null,
    ): ?int {
        if (! $audioModel->readsDurationFromSourceFile()) {
            return $audioModel->offersDuration() ? $durationSeconds : null;
        }

        if ($sourceFile === null) {
            return null;
        }

        $path = $sourceFile->getRealPath();

        return $path === false ? null : $this->durationReader->secondsOf($path);
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Models\AudioModel;
use App\Support\MediaDurationReader;
use Illuminate\Http\UploadedFile;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Длительность в секундах, по которой считается число единиц тарификации.
 * У озвучки, музыки и эффектов это заказанная пользователем величина,
 * у видов с готовым файлом — длина самого файла: загруженного пользователем
 * либо выбранного из его истории.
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
     * нельзя. У видов с готовым файлом это означает ещё и негодный файл:
     * разобрать его контейнер не удалось.
     *
     * Длительность образца озвучки голосом с записи читается так же, хотя
     * сама озвучка считается по длине текста: негодный образец обязан
     * останавливать запуск, а у двухступенчатой модели прочитанное входит
     * ещё и в цену её первой ступени.
     *
     * @param  int|null  $durationSeconds  заказанная длительность, если модель её предлагает
     * @param  UploadedFile|null  $sourceFile  загруженный файл, если вид его принимает
     * @param  Media|null  $sourceMedia  файл прежней генерации, выбранный источником
     */
    public function handle(
        AudioModel $audioModel,
        ?int $durationSeconds = null,
        ?UploadedFile $sourceFile = null,
        ?Media $sourceMedia = null,
    ): ?int {
        if (! $audioModel->readsDurationFromSourceFile()) {
            return $audioModel->offersDuration() ? $durationSeconds : null;
        }

        if ($sourceFile !== null) {
            $path = $sourceFile->getRealPath();

            return $path === false ? null : $this->durationReader->secondsOf($path);
        }

        return $sourceMedia instanceof Media ? $this->durationReader->secondsOfMedia($sourceMedia) : null;
    }
}

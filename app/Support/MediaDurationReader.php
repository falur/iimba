<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Process\Factory as ProcessFactory;
use Psr\Log\LoggerInterface;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Длительность медиафайла. Её приходится читать самим: часть моделей изменения
 * видео длину результата не предлагает — она равна длине исходного ролика, —
 * а объявить цену до запуска без неё нельзя.
 *
 * Читает `ffprobe` из пакета `ffmpeg` в образе приложения. Формат контейнера
 * разбирает он, а не PHP: своими средствами язык длительность не достаёт.
 */
final class MediaDurationReader
{
    /** Сколько ждать ответа утилиты. Секунды. */
    private const int TIMEOUT_SECONDS = 20;

    public function __construct(
        private readonly ProcessFactory $process,
        private readonly FilesystemFactory $filesystem,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Длительность файла, лежащего в медиатеке. Утилита разбора читает
     * только локальный путь, а медиа живут в объектном хранилище, поэтому
     * файл сначала кладётся во временный и убирается сразу после разбора.
     *
     * Читается он редко — при выборе готового файла источником и при запуске
     * генерации на нём, — а не на каждую отрисовку формы: цену форма считает
     * по уже прочитанной величине.
     */
    public function secondsOfMedia(Media $media): ?int
    {
        $stream = $this->filesystem->disk($media->disk)->readStream($media->getPathRelativeToRoot());

        if (! is_resource($stream)) {
            $this->logger->error(message: 'Длительность исходного файла не прочитана: файл не открылся.', context: [
                'media_id' => $media->id,
            ]);

            return null;
        }

        $path = tempnam(directory: sys_get_temp_dir(), prefix: 'media-duration-');

        if ($path === false) {
            fclose($stream);

            return null;
        }

        $copied = file_put_contents(filename: $path, data: $stream);
        fclose($stream);

        $seconds = $copied === false ? null : $this->secondsOf($path);

        unlink($path);

        return $seconds;
    }

    /**
     * Длительность файла в целых секундах с округлением вверх или `null`,
     * если прочитать её не удалось. Округление вверх — в нашу пользу:
     * провайдер тарифицирует начатую секунду.
     */
    public function secondsOf(string $path): ?int
    {
        $result = $this->process->newPendingProcess()->timeout(self::TIMEOUT_SECONDS)->run([
            'ffprobe',
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $path,
        ]);

        if (! $result->successful()) {
            $this->logger->error(message: 'Длительность исходного файла не прочитана: утилита разбора вернула ошибку.', context: [
                'exit_code' => $result->exitCode(),
            ]);

            return null;
        }

        return $this->secondsFrom(trim($result->output()));
    }

    /**
     * Целые секунды из ответа утилиты. Она отвечает дробным числом секунд,
     * поэтому дробная часть отсекается разбором строки: `float` к величине,
     * входящей в цену, не применяется.
     */
    private function secondsFrom(string $output): ?int
    {
        if (preg_match(pattern: '/^(\d+)(?:\.(\d+))?$/', subject: $output, matches: $matches) !== 1) {
            $this->logger->error(message: 'Длительность исходного файла не прочитана: утилита разбора ответила непонятным.');

            return null;
        }

        $seconds = (int) $matches[1];
        $hasFraction = ($matches[2] ?? '') !== '' && trim(string: $matches[2], characters: '0') !== '';

        $rounded = $hasFraction ? $seconds + 1 : $seconds;

        return $rounded > 0 ? $rounded : null;
    }
}

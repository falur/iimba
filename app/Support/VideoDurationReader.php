<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Process\Factory as ProcessFactory;
use Psr\Log\LoggerInterface;

/**
 * Длительность видеофайла. Её приходится читать самим: часть моделей изменения
 * видео длину результата не предлагает — она равна длине исходного ролика, —
 * а объявить цену до запуска без неё нельзя.
 *
 * Читает `ffprobe` из пакета `ffmpeg` в образе приложения. Формат контейнера
 * разбирает он, а не PHP: своими средствами язык длительность не достаёт.
 */
final class VideoDurationReader
{
    /** Сколько ждать ответа утилиты. Секунды. */
    private const int TIMEOUT_SECONDS = 20;

    public function __construct(
        private readonly ProcessFactory $process,
        private readonly LoggerInterface $logger,
    ) {}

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
            $this->logger->error(message: 'Длительность исходного ролика не прочитана: утилита разбора вернула ошибку.', context: [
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
            $this->logger->error(message: 'Длительность исходного ролика не прочитана: утилита разбора ответила непонятным.');

            return null;
        }

        $seconds = (int) $matches[1];
        $hasFraction = ($matches[2] ?? '') !== '' && trim(string: $matches[2], characters: '0') !== '';

        $rounded = $hasFraction ? $seconds + 1 : $seconds;

        return $rounded > 0 ? $rounded : null;
    }
}

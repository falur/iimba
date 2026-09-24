<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Process\Factory as ProcessFactory;
use Psr\Log\LoggerInterface;

/**
 * Приведение скачанного файла результата к mp3. Нужно оно потому, что
 * провайдер отдаёт не то, о чём договаривались: часть моделей звука к видео
 * возвращает озвученный ролик целиком, а часть моделей озвучки и музыки —
 * WAV. Сохранённые как есть, они стали бы видеофайлом и WAV-файлом под
 * расширением mp3 — и в плеере, и в скачивании, и в выборе исходного файла
 * для следующей генерации.
 *
 * Работают те же `ffprobe` и `ffmpeg` из пакета `ffmpeg` в образе приложения,
 * которыми читается длительность: разобрать контейнер своими средствами язык
 * не умеет.
 */
final class MediaMp3Converter
{
    /** Как `ffprobe` называет контейнер mp3. */
    private const string MP3_FORMAT = 'mp3';

    /** Сколько ждать ответа утилиты разбора. Секунды. */
    private const int PROBE_TIMEOUT_SECONDS = 20;

    /** Сколько ждать перекодирования. Секунды. */
    private const int CONVERT_TIMEOUT_SECONDS = 120;

    public function __construct(
        private readonly ProcessFactory $process,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Путь к файлу mp3 с содержимым скачанного: сам скачанный файл, если
     * в нём уже mp3, либо новый файл после перекодирования. `null` —
     * годного к сохранению mp3 не получилось, и сохранять нечего: об этом
     * решает вызывающий, а сам скачанный файл убирает он же.
     *
     * Формат отвечает сам файл, а не запись каталога и не имя: провайдер
     * меняет форму ответа без предупреждения, и перечень моделей, отдающих
     * ролик или WAV, устарел бы молча.
     *
     * Файл, которого утилита разбора не прочитала, годным не считается:
     * медиафайлом он не является — скачивание смотрит только на код ответа
     * и размер тела, поэтому досюда доходит и страница ошибки хранилища,
     * и оборванная загрузка. Сомнение здесь решается отказом: сохранённый
     * под именем mp3 обломок пользователь оплатил бы как результат.
     *
     * Через этот метод проходит каждый файл, уходящий в медиатеку под
     * расширением mp3, — результат генерации, дорожка разделения и образец
     * голоса. Отдельные шаги наружу не выставлены: обход одного из них уже
     * положил бы в медиатеку WAV под именем mp3, а приведение к mp3,
     * заведённое ровно против этого, осталось бы в стороне.
     */
    public function mp3Of(string $path): ?string
    {
        $format = $this->formatOf($path);

        if ($format === null) {
            $this->logger->error(message: 'Файл результата не приведён к mp3: утилита разбора файл не прочитала.');

            return null;
        }

        if ($format === self::MP3_FORMAT) {
            return $path;
        }

        $converted = $this->convert($path);

        if ($converted !== null) {
            @unlink($path);
        }

        return $converted;
    }

    /**
     * Путь к новому файлу mp3 со звуком исходного файла или `null`, если
     * перекодировать не удалось. Видеодорожка в новый файл не переносится:
     * результатом объявлен звук, а не ролик. Исходный файл остаётся
     * нетронутым — убирает его `mp3Of()`, когда перекодирование удалось.
     */
    private function convert(string $path): ?string
    {
        $converted = tempnam(directory: sys_get_temp_dir(), prefix: 'media-mp3-');

        if ($converted === false) {
            return null;
        }

        $target = $converted.'.mp3';

        $result = $this->process->newPendingProcess()->timeout(self::CONVERT_TIMEOUT_SECONDS)->run([
            'ffmpeg',
            '-v', 'error',
            '-y',
            '-i', $path,
            '-vn',
            '-acodec', 'libmp3lame',
            $target,
        ]);

        unlink($converted);

        if ($result->successful() && is_file($target) && filesize($target) > 0) {
            return $target;
        }

        $this->logger->error(message: 'Файл результата не перекодирован в mp3: утилита перекодирования вернула ошибку.', context: [
            'exit_code' => $result->exitCode(),
        ]);

        if (is_file($target)) {
            unlink($target);
        }

        return null;
    }

    /**
     * Название контейнера из ответа утилиты разбора или `null`, если файл
     * не прочитан. У mp3 это `mp3`, у WAV — `wav`, у ролика — перечень
     * родственных форматов через запятую.
     */
    private function formatOf(string $path): ?string
    {
        $result = $this->process->newPendingProcess()->timeout(self::PROBE_TIMEOUT_SECONDS)->run([
            'ffprobe',
            '-v', 'error',
            '-show_entries', 'format=format_name',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $path,
        ]);

        if (! $result->successful()) {
            return null;
        }

        $format = trim($result->output());

        return $format === '' ? null : $format;
    }
}

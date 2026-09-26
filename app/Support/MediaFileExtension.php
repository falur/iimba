<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\MediaGenerationKind;
use Psr\Log\LoggerInterface;

/**
 * Расширение файла результата по его содержимому — и заодно единственная
 * проверка того, что скачанное вообще является медиафайлом.
 *
 * Расширение берётся из байтов потому, что адрес, которым провайдер отдаёт
 * файл, расширения не обещает: форму ответа он меняет без предупреждения,
 * а адрес бывает и вовсе без имени файла. Расширение, взятое из адреса,
 * расходится с тем, что лежит в хранилище, — и именно его пользователь видит
 * при скачивании и наследует копия исходного файла в следующей генерации.
 *
 * Тот же прочитанный тип отвечает и на вопрос, годится ли файл к сохранению.
 * Скачивание смотрит только на код ответа и размер тела, поэтому до сохранения
 * доходит любой успешный ответ с непустым телом: и страница ошибки хранилища,
 * и оборванная загрузка. Файл, в котором лежит не медиа объявленного рода,
 * годным не считается — сомнение здесь решается отказом, потому что
 * сохранённый под именем png обломок пользователь оплатил бы как результат.
 *
 * Формата при этом не требуется никакого: ни у изображений, ни у видео
 * приложение ни одного формата пользователю не обещает. Прочитанный, но
 * незнакомый приложению тип оставляет запасное расширение, названное
 * вызывающим: готового результата из-за незнакомого контейнера пользователь
 * не теряет. Отвергается только то, что медиафайлом ожидаемого рода
 * не является вовсе.
 *
 * Звук идёт мимо: приложение обещает пользователю mp3, и там правило строже —
 * годность файла отвечает `MediaMp3Converter`, приводящий к mp3 всё, что
 * пришло в другом формате.
 */
final class MediaFileExtension
{
    /**
     * Типы файлов результата и расширения, под которыми они сохраняются.
     *
     * @var array<string, string>
     */
    private const array EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
        'image/bmp' => 'bmp',
        'image/tiff' => 'tiff',
        'image/svg+xml' => 'svg',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
        'video/x-matroska' => 'mkv',
        'video/mpeg' => 'mpeg',
        'video/x-msvideo' => 'avi',
        'video/x-ms-asf' => 'asf',
        'video/ogg' => 'ogv',
    ];

    public function __construct(private readonly LoggerInterface $logger) {}

    /**
     * Расширение файла по его содержимому либо запасное, если тип файла
     * приложению незнаком. `null` — сохранять нечего: медиафайла
     * объявленного рода в скачанном нет. Об этом исходе решает вызывающий,
     * и сам скачанный файл убирает тоже он.
     */
    public function of(string $path, MediaGenerationKind $kind, string $fallback): ?string
    {
        $type = $this->mediaTypeOf($path);

        if ($type === null || ! str_starts_with(haystack: $type, needle: $this->mediaTypePrefixOf($kind))) {
            $this->logger->error(message: 'Скачанный файл результата медиафайлом не является.', context: [
                'kind' => $kind->value,
                'media_type' => $type,
            ]);

            return null;
        }

        return self::EXTENSIONS[$type] ?? $fallback;
    }

    /**
     * С чего начинается тип файла, которым род генерации отдаёт результат.
     */
    private function mediaTypePrefixOf(MediaGenerationKind $kind): string
    {
        return match ($kind) {
            MediaGenerationKind::Image => 'image/',
            MediaGenerationKind::Video => 'video/',
            MediaGenerationKind::Audio => 'audio/',
        };
    }

    /**
     * Тип файла по его содержимому. `null` — прочитать не удалось. Регистр
     * приводится к нижнему: часть типов утилита называет прописными буквами
     * (`video/MP2T`), а сравнивается тип с записями в нижнем регистре.
     */
    private function mediaTypeOf(string $path): ?string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo === false) {
            return null;
        }

        $type = finfo_file(finfo: $finfo, filename: $path);
        finfo_close($finfo);

        return is_string($type) ? strtolower($type) : null;
    }
}

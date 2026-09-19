<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * Временное хранение картинок записки. Вставленная в редакторе или загруженная
 * инструментом MCP картинка до сохранения записки лежит отдельным каталогом
 * того же диска и медиатекой не учитывается: пока записки нет, прикреплять
 * файл не к чему. Временный адрес узнаётся по префиксу этого каталога — по нему
 * сохранение и находит в разметке файлы для переноса.
 */
final class ArticleAttachments
{
    /** Каталог временных картинок на диске медиа. */
    public const string DIRECTORY = 'article-attachments';

    /** Сколько живёт временная картинка, не дошедшая до сохранения записки. Часы. */
    public const int RETENTION_HOURS = 24;

    public function __construct(
        private readonly FilesystemFactory $filesystem,
        private readonly Config $config,
    ) {}

    /**
     * Положить картинку во временный каталог и вернуть её путь на диске.
     */
    public function store(string $contents, string $extension): string
    {
        $path = self::DIRECTORY.'/'.Str::uuid()->toString().'.'.Str::lower($extension);

        $this->disk()->put(path: $path, contents: $contents);

        return $path;
    }

    /**
     * Адрес временной картинки: он встаёт в разметку до сохранения записки.
     */
    public function url(string $path): string
    {
        return $this->disk()->url($path);
    }

    /**
     * Путь временной картинки на диске по её адресу в разметке. Чужой адрес
     * и адрес за пределами каталога дают `null`: сохранение переносит только
     * то, что само же и положило.
     */
    public function pathFor(string $url): ?string
    {
        $path = parse_url(url: $url, component: PHP_URL_PATH);

        if (! is_string($path)) {
            return null;
        }

        $decoded = rawurldecode($path);
        $marker = self::DIRECTORY.'/';
        $at = mb_strpos(haystack: $decoded, needle: $marker);

        if ($at === false) {
            return null;
        }

        $candidate = mb_substr(string: $decoded, start: $at);

        return preg_match(pattern: '#^'.self::DIRECTORY.'/[A-Za-z0-9._-]+$#', subject: $candidate) === 1 ? $candidate : null;
    }

    /**
     * Есть ли такая временная картинка на диске.
     */
    public function exists(string $path): bool
    {
        return $this->isTemporary($path) && $this->disk()->exists($path);
    }

    /**
     * Лежит ли путь во временном каталоге. Файл медиатеки, пришедший вместо
     * временного, переносить не нужно: он уже на месте.
     */
    public function isTemporary(string $path): bool
    {
        return preg_match(pattern: '#^'.self::DIRECTORY.'/[A-Za-z0-9._-]+$#', subject: $path) === 1;
    }

    /**
     * Убрать временные картинки, положенные раньше этого момента. Возвращает
     * число удалённых файлов.
     */
    public function pruneOlderThan(CarbonInterface $moment): int
    {
        $disk = $this->disk();
        $removed = 0;

        foreach ($disk->files(self::DIRECTORY) as $path) {
            if ($disk->lastModified($path) >= $moment->getTimestamp()) {
                continue;
            }

            if ($disk->delete($path)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Диск медиа: временные картинки лежат на нём же, только своим каталогом.
     */
    public function diskName(): string
    {
        return $this->config->string('media-library.disk_name');
    }

    private function disk(): Filesystem
    {
        return $this->filesystem->disk($this->diskName());
    }
}

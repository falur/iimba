<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Str;
use XMLReader;

/**
 * Временное хранение картинок записки. Вставленная в редакторе или загруженная
 * инструментом MCP картинка до сохранения записки лежит отдельным каталогом
 * того же диска и медиатекой не учитывается: пока записки нет, прикреплять
 * файл не к чему. Временный адрес узнаётся по префиксу этого каталога — по нему
 * сохранение и находит в разметке файлы для переноса.
 *
 * Каталог один, а дверей в него несколько — приём картинки от AI-клиента,
 * форма административной части и редактор полного текста, — поэтому правило
 * приёма живёт здесь, рядом с самим каталогом, а не у одной из дверей: перечень
 * допустимых типов, потолок размера, расширение, под которым тип сохраняется,
 * и перечень форматов теми словами, которыми двери называют его пользователю.
 * Из каталога файлы раздаются публично с медиа-домена, и тип, принятый одной
 * дверью, но отвергаемый другой, делал бы запертой только одну из них.
 */
final class ArticleAttachments
{
    /** Каталог временных картинок на диске медиа. */
    public const string DIRECTORY = 'article-attachments';

    /** Сколько живёт временная картинка, не дошедшая до сохранения записки. Часы. */
    public const int RETENTION_HOURS = 24;

    /** Потолок размера принимаемой картинки. Байты. */
    public const int MAX_BYTES = 10 * 1024 * 1024;

    /**
     * Допустимые типы картинок и расширения, под которыми они сохраняются.
     * Перечень закрыт, но `image/svg+xml` в нём есть: SVG — обычный формат
     * картинки, и схема в нём весит килобайты там, где растр весил бы
     * мегабайты. Каталог раздаётся с медиа-домена, отделённого от домена
     * приложения, поэтому разметка внутри картинки к сессии приложения
     * доступа не имеет.
     *
     * @var array<string, string>
     */
    public const array ALLOWED_TYPES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/svg+xml' => 'svg',
    ];

    /**
     * Тип векторной картинки. Он в перечне не одинок формой, но одинок тем,
     * как определяется: про него отвечает корневой элемент разметки,
     * а не утилита разбора содержимого.
     */
    private const string VECTOR_TYPE = 'image/svg+xml';

    /**
     * Допустимые форматы словами — теми же, которыми их называет пользователь.
     * Перечень один, а называют его пять разных мест: две подсказки формы,
     * уведомление редактора, отказ приёма и описание инструмента MCP. Строка
     * строится из самого перечня, потому что разойтись им нельзя — расхождение
     * здесь означает обещание, которого приём не выполняет.
     */
    public static function allowedFormats(): string
    {
        $formats = array_map(
            static fn (string $type): string => Str::before(subject: Str::after(subject: $type, search: '/'), search: '+'),
            array_keys(self::ALLOWED_TYPES),
        );

        $last = array_pop($formats);

        return implode(separator: ', ', array: $formats).' и '.$last;
    }

    public function __construct(
        private readonly FilesystemFactory $filesystem,
        private readonly Config $config,
    ) {}

    /**
     * Расширение, под которым картинка такого типа сохраняется. `null` — тип
     * не из перечня: такую картинку каталог не принимает ни одной из дверей.
     */
    public function extensionFor(string $mediaType): ?string
    {
        return self::ALLOWED_TYPES[Str::lower($mediaType)] ?? null;
    }

    /**
     * Тип картинки по её содержимому. Имя файла и заявленный клиентом тип
     * ничего не подтверждают, поэтому тип читается из самих байтов.
     * `null` — тип определить не удалось.
     *
     * Про вектор при этом отвечает не утилита разбора, а корневой элемент
     * разметки: у SVG нет двоичной сигнатуры, и утилита ищет `<svg` в начале
     * файла — отчего не узнаёт настоящую картинку с пустой строкой или
     * комментарием впереди и зато называет картинкой любую разметку, где
     * `<svg` просто встретился. Картинку же определяет корневой элемент,
     * и спрашивается он ровно в этих двух случаях.
     */
    public function mediaTypeOf(string $contents): ?string
    {
        $type = $this->sniffedTypeOf($contents);

        if ($type === null) {
            return null;
        }

        if ($type !== self::VECTOR_TYPE && array_key_exists(key: $type, array: self::ALLOWED_TYPES)) {
            return $type;
        }

        if ($this->hasSvgRootElement($contents)) {
            return self::VECTOR_TYPE;
        }

        // Утилита разбора назвала вектор там, где корневого элемента `svg`
        // нет: её ответ опровергнут, а своего у каталога нет — тип неизвестен.
        return $type === self::VECTOR_TYPE ? null : $type;
    }

    /**
     * Расширение, под которым сохраняется картинка с таким содержимым:
     * тип читается из самих байтов, а не из имени файла и не из того, чем
     * файл назвал браузер. `null` — содержимое картинкой не является
     * или её формат каталог не принимает.
     *
     * Этим методом в каталог входят все двери: ответ на одни и те же байты
     * у них один, какой бы дверью байты ни пришли.
     */
    public function extensionForContents(string $contents): ?string
    {
        $type = $this->mediaTypeOf($contents);

        return $type === null ? null : $this->extensionFor($type);
    }

    /**
     * Тип файла, каким его называет утилита разбора содержимого. Регистр
     * приводится к нижнему: перечень типов записан в нижнем.
     */
    private function sniffedTypeOf(string $contents): ?string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo === false) {
            return null;
        }

        $type = finfo_buffer(finfo: $finfo, string: $contents);
        finfo_close($finfo);

        return is_string($type) ? Str::lower($type) : null;
    }

    /**
     * Корневой элемент разметки — `svg`, то есть перед нами картинка.
     *
     * Разметка разбирается потоком и только до первого элемента: от документа
     * нужно одно имя. Сеть разбору закрыта, подстановка сущностей
     * не включается, вложенные элементы не смотрятся — `<svg>` внутри
     * страницы картинкой её не делает.
     *
     * Оборванная разметка — корень `svg` есть, а закрывающих элементов нет —
     * картинкой считается: имя корня прочитано раньше, чем разбор споткнулся.
     * Это не упущение, а то же, что каталог делает с растром: у обрезанного
     * PNG утилита разбора видит сигнатуру и называет его картинкой, хотя
     * браузер такой файл тоже не нарисует. Каталог отвечает на вопрос
     * «какого файл формата», а не «цел ли он», и вектору отвечает по тому же
     * правилу, что растру. Ответить иначе значило бы разбирать документ
     * целиком — до 10 МБ на каждую загрузку — и держать вектор строже растра.
     */
    private function hasSvgRootElement(string $contents): bool
    {
        if ($contents === '') {
            return false;
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $reader = XMLReader::XML(source: $contents, encoding: null, flags: LIBXML_NONET);

            if (! $reader instanceof XMLReader) {
                return false;
            }

            try {
                while ($reader->read()) {
                    if ($reader->nodeType !== XMLReader::ELEMENT) {
                        continue;
                    }

                    return $reader->localName === 'svg';
                }
            } finally {
                $reader->close();
            }

            return false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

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

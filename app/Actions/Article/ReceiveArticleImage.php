<?php

declare(strict_types=1);

namespace App\Actions\Article;

use App\Data\Article\ArticleImageSourceData;
use App\Support\ArticleAttachments;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Приём картинки от AI-клиента — общий и для картинки предпоказа, и для
 * изображения в тексте. Источник один из двух: адрес в сети или содержимое
 * файла, потому что диск клиента сервер MCP прочитать не может.
 *
 * Принятая картинка кладётся во временный каталог: до сохранения записки
 * прикреплять её не к чему.
 */
final class ReceiveArticleImage
{
    use AsAction;

    /** Потолок размера принимаемого файла. Байты. */
    public const int MAX_BYTES = 10 * 1024 * 1024;

    /** Срок ожидания ответа от источника. Секунды. */
    public const int TIMEOUT_SECONDS = 30;

    /**
     * Допустимые типы картинок и расширения, под которыми они сохраняются.
     *
     * @var array<string, string>
     */
    public const array ALLOWED_TYPES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly ArticleAttachments $attachments,
    ) {}

    /**
     * Возвращает путь принятой картинки во временном каталоге.
     *
     * @throws ArticleImageRejectedException источник непригоден, тип не тот или файл слишком велик
     */
    public function handle(ArticleImageSourceData $source): string
    {
        $contents = $this->contents($source);

        if ($contents === '') {
            throw ArticleImageRejectedException::make('Картинка пустая.');
        }

        if (strlen($contents) > self::MAX_BYTES) {
            throw ArticleImageRejectedException::make(sprintf(
                'Картинка больше %d МБ.',
                intdiv(num1: self::MAX_BYTES, num2: 1024 * 1024),
            ));
        }

        return $this->attachments->store(contents: $contents, extension: $this->extension($contents));
    }

    /**
     * Байты картинки: из переданного содержимого или скачанные по адресу.
     */
    private function contents(ArticleImageSourceData $source): string
    {
        if ($source->contents !== null && $source->contents !== '') {
            $decoded = base64_decode(string: $source->contents, strict: true);

            if ($decoded === false) {
                throw ArticleImageRejectedException::make('Содержимое картинки не читается: ожидается base64.');
            }

            return $decoded;
        }

        if ($source->url === null || $source->url === '') {
            throw ArticleImageRejectedException::make('Не указано, откуда брать картинку: нужен адрес или содержимое файла.');
        }

        return $this->download($source->url);
    }

    /**
     * Скачать картинку по адресу. Переадресации не выполняются, адреса
     * приватных диапазонов отклоняются: иначе адресом можно было бы
     * дотянуться до служб внутренней сети.
     */
    private function download(string $url): string
    {
        $this->assertPublicAddress($url);

        try {
            $response = $this->http
                ->withoutRedirecting()
                ->timeout(self::TIMEOUT_SECONDS)
                ->get($url);
        } catch (ConnectionException) {
            throw ArticleImageRejectedException::make('Источник картинки не ответил.');
        }

        if (! $response->successful()) {
            throw ArticleImageRejectedException::make(sprintf(
                'Источник картинки ответил кодом %d.',
                $response->status(),
            ));
        }

        return $response->body();
    }

    /**
     * Адрес годится, только если это `http` или `https` и он не ведёт
     * в приватный или служебный диапазон.
     */
    private function assertPublicAddress(string $url): void
    {
        $scheme = parse_url(url: $url, component: PHP_URL_SCHEME);
        $host = parse_url(url: $url, component: PHP_URL_HOST);

        if (! is_string($scheme) || ! in_array(needle: strtolower($scheme), haystack: ['http', 'https'], strict: true)) {
            throw ArticleImageRejectedException::make('Адрес картинки принимается только по http или https.');
        }

        if (! is_string($host) || $host === '') {
            throw ArticleImageRejectedException::make('В адресе картинки нет узла.');
        }

        foreach ($this->addressesOf($host) as $address) {
            if (filter_var(value: $address, filter: FILTER_VALIDATE_IP, options: FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw ArticleImageRejectedException::make('Адрес картинки ведёт в приватную сеть.');
            }
        }
    }

    /**
     * Адреса узла. Имя, которое не разрешается, оставляет перечень пустым:
     * до такого источника запрос всё равно не дойдёт.
     *
     * @return array<int, string>
     */
    private function addressesOf(string $host): array
    {
        if (strtolower($host) === 'localhost') {
            return ['127.0.0.1'];
        }

        if (filter_var(value: $host, filter: FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $addresses = gethostbynamel($host);

        return $addresses === false ? [] : $addresses;
    }

    /**
     * Расширение по фактическому типу файла. Тип читается из самих байтов,
     * а не из имени: имя приходит от клиента и ничего не подтверждает.
     */
    private function extension(string $contents): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo === false) {
            throw ArticleImageRejectedException::make('Тип картинки определить не удалось.');
        }

        $type = finfo_buffer(finfo: $finfo, string: $contents);
        finfo_close($finfo);

        if (! is_string($type) || ! array_key_exists(key: $type, array: self::ALLOWED_TYPES)) {
            throw ArticleImageRejectedException::make(
                'Такой тип картинки не принимается. Допустимы png, jpeg, webp и gif.',
            );
        }

        return self::ALLOWED_TYPES[$type];
    }
}

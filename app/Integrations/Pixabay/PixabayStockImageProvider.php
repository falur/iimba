<?php

declare(strict_types=1);

namespace App\Integrations\Pixabay;

use App\Data\Provider\StockImageData;
use App\Data\Provider\StockImageFileData;
use App\Data\Provider\StockImagePageData;
use App\Data\Provider\StockImageSourceData;
use App\Enums\StockImageFailureReason;
use App\Enums\StockImageOrder;
use App\Enums\StockImageType;
use App\Integrations\Contracts\StockImageProvider;
use App\Support\OutgoingRateWindow;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Spatie\LaravelData\Data;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

/**
 * Реализация стокового источника для Pixabay. Единственное место, знающее
 * о его адресах, параметрах запроса, полях ответа и заголовках предела
 * частоты. Наружу уходят только строка запроса и параметры фильтра.
 *
 * Каждый ответ кладётся в кэш: этого требует соглашение провайдера, и тем же
 * кэшем держится общее на всё приложение окно частоты обращений. Одинаковый
 * запрос, ушедший наружу, держит именованную блокировку, а такой же второй
 * дожидается его результата в кэше вместо второго места в окне.
 */
final class PixabayStockImageProvider implements StockImageProvider
{
    /** Имя окна частоты: предел провайдер считает на всю учётную запись проекта. */
    private const string WINDOW = 'pixabay';

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly Cache $cache,
        private readonly OutgoingRateWindow $window,
        private readonly LoggerInterface $logger,
    ) {}

    public function searchImages(
        StockImageType $type,
        ?string $query,
        StockImageOrder $order,
        int $page,
    ): StockImagePageData {
        if (! $this->isConfigured()) {
            $this->logger->error(message: 'Выдача стока не запрошена: ключ доступа к Pixabay не задан.', context: [
                'reason' => StockImageFailureReason::ProviderUnavailable->value,
                'type' => $type->value,
            ]);

            return StockImagePageData::failed(StockImageFailureReason::ProviderUnavailable);
        }

        $cacheKey = $this->searchKey(type: $type, query: $query, order: $order, page: $page);
        $cached = $this->cachedPage($cacheKey);

        if ($cached instanceof StockImagePageData) {
            return $cached;
        }

        $timeout = $this->config->integer('pixabay.timeouts.search');
        $lock = $this->window->lock(name: self::WINDOW, subject: $cacheKey, seconds: $this->lockSeconds($timeout));

        if (! $lock->get()) {
            $awaited = $this->waitForCachedPage($cacheKey);

            return $awaited instanceof StockImagePageData
                ? $awaited
                : StockImagePageData::failed(StockImageFailureReason::RateLimited);
        }

        try {
            return $this->fetchPage(
                type: $type,
                query: $query,
                order: $order,
                page: $page,
                cacheKey: $cacheKey,
                timeout: $timeout,
            );
        } finally {
            $lock->release();
        }
    }

    public function downloadImage(int $imageId): StockImageFileData
    {
        if (! $this->isConfigured()) {
            $this->logger->error(message: 'Картинка стока не скачана: ключ доступа к Pixabay не задан.', context: [
                'reason' => StockImageFailureReason::ProviderUnavailable->value,
            ]);

            return StockImageFileData::failed(StockImageFailureReason::ProviderUnavailable);
        }

        $source = $this->source($imageId);

        if ($source instanceof StockImageFailureReason) {
            return StockImageFileData::failed($source);
        }

        return $this->download($source);
    }

    public function isConfigured(): bool
    {
        return $this->key() !== null;
    }

    /**
     * Страница выдачи от провайдера: место в окне, запрос, разбор ответа
     * и кэш. Отказ провайдера кэшем не запоминается — следующая попытка
     * должна дойти до источника.
     */
    private function fetchPage(
        StockImageType $type,
        ?string $query,
        StockImageOrder $order,
        int $page,
        string $cacheKey,
        int $timeout,
    ): StockImagePageData {
        // Пока запрос ждал блокировку, такой же мог уже положить свой ответ.
        $cached = $this->cachedPage($cacheKey);

        if ($cached instanceof StockImagePageData) {
            return $cached;
        }

        if (! $this->takePlace()) {
            $this->logger->warning(message: 'Выдача стока не запрошена: окно частоты обращений исчерпано.', context: [
                'reason' => StockImageFailureReason::RateLimited->value,
                'type' => $type->value,
            ]);

            return StockImagePageData::failed(StockImageFailureReason::RateLimited);
        }

        try {
            $response = $this->request($timeout)->get(url: $this->url(), query: $this->searchQuery(
                type: $type,
                query: $query,
                order: $order,
                page: $page,
            ));
        } catch (ConnectionException) {
            $this->logger->error(message: 'Сток не ответил на запрос выдачи.', context: [
                'reason' => StockImageFailureReason::ProviderUnavailable->value,
                'type' => $type->value,
            ]);

            return StockImagePageData::failed(StockImageFailureReason::ProviderUnavailable);
        }

        if ($response->status() === HttpStatus::HTTP_TOO_MANY_REQUESTS) {
            $this->closeWindow($response);

            return StockImagePageData::failed(StockImageFailureReason::RateLimited);
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Сток ответил ошибкой на запрос выдачи.', context: [
                'reason' => StockImageFailureReason::ProviderUnavailable->value,
                'type' => $type->value,
                'status' => $response->status(),
            ]);

            return StockImagePageData::failed(StockImageFailureReason::ProviderUnavailable);
        }

        $images = $this->imagesOf($response->json());

        $found = StockImagePageData::found(
            images: $images,
            nextPage: $this->nextPageOf(payload: $response->json(), page: $page, shown: count($images)),
        );

        $this->remember(cacheKey: $cacheKey, value: $found);

        return $found;
    }

    /**
     * Описание картинки по её идентификатору: из кэша, из ответа провайдера
     * либо причина отказа.
     */
    private function source(int $imageId): StockImageSourceData|StockImageFailureReason
    {
        $cacheKey = $this->imageKey($imageId);
        $cached = $this->cachedSource($cacheKey);

        if ($cached instanceof StockImageSourceData) {
            return $cached;
        }

        $timeout = $this->config->integer('pixabay.timeouts.search');
        $lock = $this->window->lock(name: self::WINDOW, subject: $cacheKey, seconds: $this->lockSeconds($timeout));

        if (! $lock->get()) {
            $awaited = $this->waitForCachedSource($cacheKey);

            return $awaited instanceof StockImageSourceData
                ? $awaited
                : StockImageFailureReason::RateLimited;
        }

        try {
            return $this->fetchSource(imageId: $imageId, cacheKey: $cacheKey, timeout: $timeout);
        } finally {
            $lock->release();
        }
    }

    /**
     * Описание картинки от провайдера. Неизвестный ему идентификатор — отказ
     * причиной, а не ошибка: страница выдачи у пользователя уже открыта,
     * и картинка могла исчезнуть уже после её показа.
     */
    private function fetchSource(int $imageId, string $cacheKey, int $timeout): StockImageSourceData|StockImageFailureReason
    {
        $cached = $this->cachedSource($cacheKey);

        if ($cached instanceof StockImageSourceData) {
            return $cached;
        }

        if (! $this->takePlace()) {
            $this->logger->warning(message: 'Картинка стока не запрошена: окно частоты обращений исчерпано.', context: [
                'reason' => StockImageFailureReason::RateLimited->value,
            ]);

            return StockImageFailureReason::RateLimited;
        }

        try {
            $response = $this->request($timeout)->get(url: $this->url(), query: [
                'key' => (string) $this->key(),
                'id' => $imageId,
            ]);
        } catch (ConnectionException) {
            $this->logger->error(message: 'Сток не ответил на запрос картинки.', context: [
                'reason' => StockImageFailureReason::ProviderUnavailable->value,
            ]);

            return StockImageFailureReason::ProviderUnavailable;
        }

        if ($response->status() === HttpStatus::HTTP_TOO_MANY_REQUESTS) {
            $this->closeWindow($response);

            return StockImageFailureReason::RateLimited;
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Сток ответил ошибкой на запрос картинки.', context: [
                'reason' => StockImageFailureReason::ProviderUnavailable->value,
                'status' => $response->status(),
            ]);

            return StockImageFailureReason::ProviderUnavailable;
        }

        $source = $this->sourceOf($response->json());

        if (! $source instanceof StockImageSourceData) {
            return StockImageFailureReason::NotFound;
        }

        $this->remember(cacheKey: $cacheKey, value: $source);

        return $source;
    }

    /**
     * Скачать файл картинки во временный каталог. Адрес берётся из ответа
     * провайдера, а не из браузера, и в память файл не читается.
     */
    private function download(StockImageSourceData $source): StockImageFileData
    {
        $path = $this->temporaryPath($source->fileUrl);

        if ($path === null) {
            $this->logger->error(message: 'Картинка стока не скачана: временный файл не заведён.', context: [
                'reason' => StockImageFailureReason::ProviderUnavailable->value,
            ]);

            return StockImageFileData::failed(StockImageFailureReason::ProviderUnavailable);
        }

        $response = $this->downloadWithRetries(source: $source, path: $path);

        if ($response === null || $response->failed()) {
            return $this->discard($path);
        }

        clearstatcache(clear_realpath_cache: false, filename: $path);
        $size = filesize($path);

        if ($size === false || $size === 0) {
            $this->logger->error(message: 'Скачанный файл картинки стока оказался пустым.', context: [
                'reason' => StockImageFailureReason::ProviderUnavailable->value,
            ]);

            return $this->discard($path);
        }

        return StockImageFileData::downloaded(
            path: $path,
            fileName: $this->fileNameOf($source->fileUrl),
            pageUrl: $source->pageUrl,
            authorName: $source->authorName,
        );
    }

    /**
     * Повторяем только скачивание: запись в галерее ещё не создана.
     * Все попытки и паузы укладываются в прежний бюджет скачивания.
     */
    private function downloadWithRetries(StockImageSourceData $source, string $path): ?Response
    {
        $deadline = microtime(true) + $this->config->integer('pixabay.timeouts.download');
        $response = null;
        $attempts = 0;

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $remaining = (int) ceil($deadline - microtime(true));

            if ($remaining < 1) {
                break;
            }

            $response = null;
            $attempts++;

            try {
                $response = $this->request($remaining)->sink($path)->get($source->fileUrl);
            } catch (ConnectionException) {
                // Обрыв соединения допускает повторное скачивание того же файла.
            }

            clearstatcache(clear_realpath_cache: false, filename: $path);

            if ($response?->successful() && filesize($path) > 0) {
                return $response;
            }

            $retryable = $response === null || $response->serverError()
                || in_array(needle: $response->status(), haystack: [200, 204, 408, 429], strict: true);

            if (! $retryable || $attempt === 5) {
                break;
            }

            $delay = $this->downloadRetryDelay(response: $response, attempt: $attempt);

            if ($delay + 1 >= $deadline - microtime(true)) {
                break;
            }

            Sleep::for($delay)->seconds();
        }

        $this->logger->error(message: 'Файл картинки стока не скачан после повторных попыток.', context: [
            'reason' => StockImageFailureReason::ProviderUnavailable->value,
            'status' => $response?->status(),
            'attempts' => $attempts,
        ]);

        return null;
    }

    private function downloadRetryDelay(?Response $response, int $attempt): int
    {
        $header = trim((string) $response?->header('Retry-After'));
        $delay = 2 ** ($attempt - 1);

        if (ctype_digit($header)) {
            return max($delay, (int) $header);
        }

        $date = $header === '' ? false : strtotime($header);

        return $date === false ? $delay : max($delay, $date - time());
    }

    /**
     * Параметры запроса выдачи. Пустая строка поиска в запрос не попадает:
     * без неё провайдер отдаёт популярную выдачу выбранного вида.
     *
     * @return array<string, scalar>
     */
    private function searchQuery(
        StockImageType $type,
        ?string $query,
        StockImageOrder $order,
        int $page,
    ): array {
        $parameters = [
            'key' => (string) $this->key(),
            'image_type' => $type->value,
            'order' => $order->value,
            'page' => $page,
            'per_page' => $this->config->integer('pixabay.per_page'),
            'safesearch' => $this->config->boolean('pixabay.safe_search') ? 'true' : 'false',
            'lang' => $this->config->string('pixabay.language'),
        ];

        $search = trim((string) $query);

        if ($search !== '') {
            $parameters['q'] = $search;
        }

        return $parameters;
    }

    /**
     * Картинки страницы выдачи. Запись без адреса превью или страницы
     * пропускается: показать её плитке нечем.
     *
     * @return array<int, StockImageData>
     */
    private function imagesOf(mixed $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $hits = $payload['hits'] ?? null;

        if (! is_array($hits)) {
            return [];
        }

        $images = [];

        foreach ($hits as $hit) {
            if (! is_array($hit)) {
                continue;
            }

            $id = $this->intOf(payload: $hit, key: 'id');
            $previewUrl = $this->stringOf(payload: $hit, key: 'webformatURL')
                ?? $this->stringOf(payload: $hit, key: 'previewURL');
            $pageUrl = $this->stringOf(payload: $hit, key: 'pageURL');

            if ($id === null || $previewUrl === null || $pageUrl === null) {
                continue;
            }

            $images[] = new StockImageData(
                id: $id,
                previewUrl: $previewUrl,
                previewWidth: $this->intOf(payload: $hit, key: 'webformatWidth') ?? 0,
                previewHeight: $this->intOf(payload: $hit, key: 'webformatHeight') ?? 0,
                pageUrl: $pageUrl,
                authorName: $this->stringOf(payload: $hit, key: 'user') ?? '',
            );
        }

        return $images;
    }

    /**
     * Номер следующей страницы или `null`, когда выдача кончилась. Дальше
     * предела доступных результатов провайдер отвечает ошибкой, поэтому
     * кнопка следующей страницы до него не доводит.
     */
    private function nextPageOf(mixed $payload, int $page, int $shown): ?int
    {
        if ($shown === 0 || ! is_array($payload)) {
            return null;
        }

        $totalHits = $this->intOf(payload: $payload, key: 'totalHits') ?? 0;
        $available = min($totalHits, $this->config->integer('pixabay.max_results'));

        return $page * $this->config->integer('pixabay.per_page') < $available ? $page + 1 : null;
    }

    /**
     * Описание картинки из ответа по идентификатору. Пустая выдача означает,
     * что такой картинки у провайдера больше нет.
     */
    private function sourceOf(mixed $payload): ?StockImageSourceData
    {
        if (! is_array($payload)) {
            return null;
        }

        $hits = $payload['hits'] ?? null;

        if (! is_array($hits)) {
            return null;
        }

        $hit = reset($hits);

        if (! is_array($hit)) {
            return null;
        }

        $fileUrl = $this->stringOf(payload: $hit, key: 'largeImageURL')
            ?? $this->stringOf(payload: $hit, key: 'webformatURL');
        $pageUrl = $this->stringOf(payload: $hit, key: 'pageURL');

        if ($fileUrl === null || $pageUrl === null) {
            return null;
        }

        return new StockImageSourceData(
            fileUrl: $fileUrl,
            pageUrl: $pageUrl,
            authorName: $this->stringOf(payload: $hit, key: 'user') ?? '',
        );
    }

    /**
     * Взять место в общем окне частоты.
     */
    private function takePlace(): bool
    {
        return $this->window->take(
            name: self::WINDOW,
            limit: $this->config->integer('pixabay.rate.limit'),
            windowSeconds: $this->config->integer('pixabay.rate.window'),
            waitBudgetSeconds: $this->config->integer('pixabay.rate.wait_budget'),
            waitStepMilliseconds: $this->config->integer('pixabay.rate.wait_step_milliseconds'),
        );
    }

    /**
     * Закрыть окно до момента, названного провайдером: пока предел его
     * учётной записи не сброшен, остальные обработчики наружу не ходят.
     */
    private function closeWindow(Response $response): void
    {
        $reset = (int) $response->header('X-RateLimit-Reset');
        $seconds = $reset > 0 ? $reset : $this->config->integer('pixabay.rate.window');

        $this->window->close(name: self::WINDOW, seconds: $seconds);

        $this->logger->warning(message: 'Сток отказал по частоте обращений и закрыл окно.', context: [
            'reason' => StockImageFailureReason::RateLimited->value,
            'reset' => $seconds,
        ]);
    }

    /**
     * Запомнить ответ провайдера. В кэш уходит JSON, а не сам объект:
     * хранилище кэша приложения классы из него не восстанавливает
     * — `cache.serializable_classes` — и положенный объектом ответ
     * читался бы обратно неполным классом, то есть не читался бы вовсе.
     */
    private function remember(string $cacheKey, Data $value): void
    {
        $this->cache->put(
            key: $cacheKey,
            value: $value->toJson(),
            ttl: $this->config->integer('pixabay.cache_ttl'),
        );
    }

    /**
     * Ответ, уже лежащий в кэше, в том виде, в каком он туда положен.
     */
    private function cachedJson(string $cacheKey): ?string
    {
        $value = $this->cache->get($cacheKey);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Страница выдачи из кэша.
     */
    private function cachedPage(string $cacheKey): ?StockImagePageData
    {
        $json = $this->cachedJson($cacheKey);

        return $json === null ? null : StockImagePageData::from($json);
    }

    /**
     * Описание картинки из кэша.
     */
    private function cachedSource(string $cacheKey): ?StockImageSourceData
    {
        $json = $this->cachedJson($cacheKey);

        return $json === null ? null : StockImageSourceData::from($json);
    }

    /**
     * Дождаться страницы выдачи, которую прямо сейчас получает такой же
     * запрос.
     */
    private function waitForCachedPage(string $cacheKey): ?StockImagePageData
    {
        $json = $this->waitForCachedJson($cacheKey);

        return $json === null ? null : StockImagePageData::from($json);
    }

    /**
     * Дождаться описания картинки, которое прямо сейчас получает такой же
     * запрос.
     */
    private function waitForCachedSource(string $cacheKey): ?StockImageSourceData
    {
        $json = $this->waitForCachedJson($cacheKey);

        return $json === null ? null : StockImageSourceData::from($json);
    }

    /**
     * Дождаться ответа, который прямо сейчас получает такой же запрос. Ждём
     * равными шагами и не дольше того же бюджета, что и место в окне: дольше
     * него обработчик не держится.
     */
    private function waitForCachedJson(string $cacheKey): ?string
    {
        $step = $this->config->integer('pixabay.rate.wait_step_milliseconds');
        $steps = $step > 0
            ? intdiv(num1: $this->config->integer('pixabay.rate.wait_budget') * 1000, num2: $step)
            : 0;

        for ($attempt = 0; $attempt < $steps; $attempt++) {
            Sleep::usleep($step * 1000);

            $cached = $this->cachedJson($cacheKey);

            if ($cached !== null) {
                return $cached;
            }
        }

        return null;
    }

    /**
     * Запрос к провайдеру с его сроком ожидания. Прокси у стока свой
     * и по умолчанию пустой: пустой адрес означает прямое обращение,
     * а не недоступность. На рабочем сервере он задан — оттуда Pixabay
     * напрямую не отвечает.
     */
    private function request(int $timeout): PendingRequest
    {
        $request = $this->http->acceptJson()->timeout($timeout);
        $proxy = $this->proxy();

        return $proxy === null ? $request : $request->withOptions(['proxy' => $proxy]);
    }

    /**
     * Сколько держится блокировка одинакового обращения: дольше самого
     * запроса вместе с ожиданием места в окне.
     */
    private function lockSeconds(int $timeout): int
    {
        return $timeout + $this->config->integer('pixabay.rate.wait_budget');
    }

    private function url(): string
    {
        return $this->config->string('pixabay.url');
    }

    private function key(): ?string
    {
        $key = trim($this->config->string('pixabay.key'));

        return $key === '' ? null : $key;
    }

    private function proxy(): ?string
    {
        $proxy = trim($this->config->string('pixabay.proxy'));

        return $proxy === '' ? null : $proxy;
    }

    private function searchKey(
        StockImageType $type,
        ?string $query,
        StockImageOrder $order,
        int $page,
    ): string {
        return 'pixabay:search:'.sha1(implode(separator: '|', array: [
            $type->value,
            mb_strtolower(trim((string) $query)),
            $order->value,
            (string) $page,
            (string) $this->config->integer('pixabay.per_page'),
            $this->config->string('pixabay.language'),
            $this->config->boolean('pixabay.safe_search') ? '1' : '0',
        ]));
    }

    private function imageKey(int $imageId): string
    {
        return 'pixabay:image:'.$imageId;
    }

    /**
     * Пустой временный файл под скачиваемую картинку или `null`, если завести
     * его не удалось. Расширение сохраняется: по нему медиатека узнаёт формат.
     */
    private function temporaryPath(string $fileUrl): ?string
    {
        $path = sprintf(
            '%s/%s',
            sys_get_temp_dir(),
            Str::uuid()->toString().'-'.$this->fileNameOf($fileUrl),
        );

        return @touch($path) ? $path : null;
    }

    /**
     * Имя файла из адреса картинки. Оно же становится именем записи галереи,
     * поэтому пустым не бывает.
     */
    private function fileNameOf(string $fileUrl): string
    {
        $path = (string) parse_url(url: $fileUrl, component: PHP_URL_PATH);
        $name = basename($path);

        return $name === '' || ! str_contains(haystack: $name, needle: '.') ? 'pixabay.jpg' : $name;
    }

    private function discard(string $path): StockImageFileData
    {
        @unlink($path);

        return StockImageFileData::failed(StockImageFailureReason::ProviderUnavailable);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function intOf(array $payload, string $key): ?int
    {
        $value = $payload[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function stringOf(array $payload, string $key): ?string
    {
        $value = $payload[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}

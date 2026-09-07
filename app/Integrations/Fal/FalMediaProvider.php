<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

use App\Data\Image\ImageGenerationParameterData;
use App\Data\Provider\ImageModelCatalogData;
use App\Data\Provider\MediaBillingEventData;
use App\Data\Provider\MediaBillingEventsData;
use App\Data\Provider\MediaGenerationRequestData;
use App\Data\Provider\MediaImageData;
use App\Data\Provider\MediaModelPriceData;
use App\Data\Provider\MediaResultData;
use App\Data\Provider\MediaStatusData;
use App\Data\Provider\MediaSubmissionData;
use App\Enums\ImageParameter;
use App\Enums\MediaFailureReason;
use App\Enums\MediaRequestStatus;
use App\Enums\MediaSourceImageField;
use App\Integrations\Contracts\MediaProvider;
use App\Support\UsdPrice;
use Carbon\CarbonImmutable;
use Illuminate\Config\Repository as Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

/**
 * Реализация контракта медиа для fal. Единственное место, знающее о его
 * протоколе, путях и единицах. Наружу уходят только промпт, значения параметров
 * и содержимое исходного файла: ни идентификатора пользователя, ни генерации,
 * ни сведений о балансе в запросе нет. Webhook не используется — приложение
 * само опрашивает очередь.
 */
final class FalMediaProvider implements MediaProvider
{
    /**
     * Сколько раз страница счёта запрашивается заново, когда провайдер
     * ограничил частоту обращений. Исчерпанные попытки — недоступность.
     */
    private const int BILLING_EVENTS_ATTEMPTS = 3;

    /** Пауза перед повтором, когда провайдер её не назвал. Секунды. */
    private const int BILLING_EVENTS_RETRY_AFTER_SECONDS = 5;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
        private readonly FalImageModelCatalog $catalog,
        private readonly UsdPrice $usdPrice,
    ) {}

    public function imageModelDescriptions(array $modelCodes): ImageModelCatalogData
    {
        $proxy = $this->proxy();

        if ($proxy === null) {
            $this->logger->error(message: 'Каталог моделей изображений не запрошен: прокси к провайдеру не задан.', context: [
                'reason' => MediaFailureReason::ProxyUnavailable->value,
            ]);

            return ImageModelCatalogData::unavailable();
        }

        $descriptions = [];
        $missingModelCodes = [];
        $unsupportedModelCodes = [];

        foreach (array_chunk(array: $modelCodes, length: max(1, $this->config->integer('fal.catalog_batch_size'))) as $batch) {
            $items = $this->fetchModels(proxy: $proxy, modelCodes: $batch);

            if ($items === null) {
                return ImageModelCatalogData::unavailable();
            }

            $prices = $this->fetchPrices(proxy: $proxy, modelCodes: $batch);

            if ($prices === null) {
                return ImageModelCatalogData::unavailable();
            }

            $batchCatalog = $this->catalog->fromItems(items: $items, prices: $prices, modelCodes: $batch);

            $descriptions = array_merge($descriptions, $batchCatalog->descriptions);
            $missingModelCodes = array_merge($missingModelCodes, $batchCatalog->missingModelCodes);
            $unsupportedModelCodes = array_merge($unsupportedModelCodes, $batchCatalog->unsupportedModelCodes);
        }

        if ($unsupportedModelCodes !== []) {
            $this->logger->error(message: 'Модели перечня не поддерживаются приложением и в каталог не импортированы.', context: [
                'model_codes' => $unsupportedModelCodes,
            ]);
        }

        return ImageModelCatalogData::available(
            descriptions: $descriptions,
            missingModelCodes: $missingModelCodes,
            unsupportedModelCodes: $unsupportedModelCodes,
        );
    }

    public function submitImageGeneration(MediaGenerationRequestData $request): MediaSubmissionData
    {
        $proxy = $this->proxy();

        if ($proxy === null) {
            $this->logger->error(message: 'Генерация не поставлена в очередь: прокси к провайдеру не задан.', context: [
                'reason' => MediaFailureReason::ProxyUnavailable->value,
            ]);

            return MediaSubmissionData::failed(MediaFailureReason::ProxyUnavailable);
        }

        try {
            $response = $this->request(proxy: $proxy, timeout: 'submit')
                ->post(url: $this->queueEndpoint($request->modelCode), data: $this->submissionBody($request));
        } catch (ConnectionException $exception) {
            $reason = $this->connectionFailureReason($exception);

            $this->logger->error(message: 'Постановка генерации в очередь не выполнена.', context: [
                'reason' => $reason->value,
            ]);

            return MediaSubmissionData::failed($reason);
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Провайдер отказал в постановке генерации в очередь.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
                'status' => $response->status(),
            ]);

            return MediaSubmissionData::failed(MediaFailureReason::ProviderError);
        }

        $requestId = $this->stringOf(payload: $response->json(), key: 'request_id');

        if ($requestId === null) {
            $this->logger->error(message: 'Провайдер не вернул идентификатор запроса генерации.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
            ]);

            return MediaSubmissionData::failed(MediaFailureReason::ProviderError);
        }

        return MediaSubmissionData::submitted($requestId);
    }

    public function imageRequestStatus(string $modelCode, string $requestId): MediaStatusData
    {
        $proxy = $this->proxy();

        if ($proxy === null) {
            $this->logger->error(message: 'Статус генерации не запрошен: прокси к провайдеру не задан.', context: [
                'reason' => MediaFailureReason::ProxyUnavailable->value,
            ]);

            return MediaStatusData::failed(MediaFailureReason::ProxyUnavailable);
        }

        try {
            $response = $this->request(proxy: $proxy, timeout: 'status')
                ->get($this->queueRequestEndpoint(modelCode: $modelCode, requestId: $requestId).'/status');
        } catch (ConnectionException $exception) {
            $reason = $this->connectionFailureReason($exception);

            $this->logger->error(message: 'Опрос статуса генерации не выполнен.', context: [
                'reason' => $reason->value,
            ]);

            return MediaStatusData::failed($reason);
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Провайдер ответил ошибкой на опрос статуса генерации.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
                'status' => $response->status(),
            ]);

            return MediaStatusData::failed(MediaFailureReason::ProviderError);
        }

        $status = $this->statusOf($this->stringOf(payload: $response->json(), key: 'status'));

        if (! $status instanceof MediaRequestStatus) {
            $this->logger->error(message: 'Провайдер вернул неизвестное состояние запроса генерации.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
            ]);

            return MediaStatusData::failed(MediaFailureReason::ProviderError);
        }

        return MediaStatusData::of($status);
    }

    public function imageRequestResult(string $modelCode, string $requestId): MediaResultData
    {
        $proxy = $this->proxy();

        if ($proxy === null) {
            $this->logger->error(message: 'Результат генерации не запрошен: прокси к провайдеру не задан.', context: [
                'reason' => MediaFailureReason::ProxyUnavailable->value,
            ]);

            return MediaResultData::failed(MediaFailureReason::ProxyUnavailable);
        }

        try {
            $response = $this->request(proxy: $proxy, timeout: 'status')
                ->get($this->queueRequestEndpoint(modelCode: $modelCode, requestId: $requestId));
        } catch (ConnectionException $exception) {
            $reason = $this->connectionFailureReason($exception);

            $this->logger->error(message: 'Результат генерации не получен.', context: [
                'reason' => $reason->value,
            ]);

            return MediaResultData::failed($reason);
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Провайдер ответил ошибкой на запрос результата генерации.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
                'status' => $response->status(),
            ]);

            return MediaResultData::failed(MediaFailureReason::ProviderError);
        }

        $images = $this->imagesOf($response->json());

        if ($images === []) {
            $this->logger->error(message: 'Провайдер вернул результат генерации без изображений.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
            ]);

            return MediaResultData::failed(MediaFailureReason::ProviderError);
        }

        return MediaResultData::completed($images);
    }

    public function downloadImage(string $url): ?string
    {
        $proxy = $this->proxy();

        if ($proxy === null) {
            $this->logger->error(message: 'Изображение результата не скачано: прокси к провайдеру не задан.', context: [
                'reason' => MediaFailureReason::ProxyUnavailable->value,
            ]);

            return null;
        }

        try {
            $response = $this->http
                ->timeout($this->config->integer('fal.timeouts.download'))
                ->withOptions(['proxy' => $proxy])
                ->get($url);
        } catch (ConnectionException $exception) {
            $this->logger->error(message: 'Изображение результата не скачано.', context: [
                'reason' => $this->connectionFailureReason($exception)->value,
            ]);

            return null;
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Хранилище провайдера ответило ошибкой на скачивание изображения.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
                'status' => $response->status(),
            ]);

            return null;
        }

        $contents = $response->body();

        if ($contents === '') {
            $this->logger->error(message: 'Скачанное изображение результата оказалось пустым.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
            ]);

            return null;
        }

        return $contents;
    }

    public function billingEvents(CarbonImmutable $start, CarbonImmutable $end): MediaBillingEventsData
    {
        $proxy = $this->proxy();

        if ($proxy === null) {
            $this->logger->error(message: 'Счёт провайдера не запрошен: прокси к провайдеру не задан.', context: [
                'reason' => MediaFailureReason::ProxyUnavailable->value,
            ]);

            return MediaBillingEventsData::unavailable(MediaFailureReason::ProxyUnavailable);
        }

        $adminKey = $this->adminKey();

        if ($adminKey === null) {
            $this->logger->error(message: 'Счёт провайдера не запрошен: ключ платформенного API не задан.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
            ]);

            return MediaBillingEventsData::unavailable(MediaFailureReason::ProviderError);
        }

        $events = [];
        $cursor = null;

        do {
            $page = $this->requestBillingEventsPage(
                proxy: $proxy,
                adminKey: $adminKey,
                endpoint: $this->billingEventsEndpoint(start: $start, end: $end, cursor: $cursor),
            );

            if ($page instanceof MediaFailureReason) {
                return MediaBillingEventsData::unavailable($page);
            }

            $payload = $page->json();
            $payload = is_array($payload) ? $payload : [];

            $events = array_merge($events, $this->billingEventsOf($payload));

            $cursor = is_string($payload['next_cursor'] ?? null) ? $payload['next_cursor'] : null;
            $hasMore = (bool) ($payload['has_more'] ?? false);
        } while ($hasMore && $cursor !== null);

        return MediaBillingEventsData::available($events);
    }

    /**
     * Одна страница счёта. Ограничение частоты — штатная ситуация, а не сбой:
     * провайдер называет паузу заголовком, после неё запрашивается та же
     * страница. Исчерпанные попытки означают недоступность: пропустить
     * страницу нельзя, иначе часть запросов осталась бы без счёта.
     */
    private function requestBillingEventsPage(string $proxy, string $adminKey, string $endpoint): Response|MediaFailureReason
    {
        for ($attempt = 1; $attempt <= self::BILLING_EVENTS_ATTEMPTS; $attempt++) {
            try {
                $response = $this->request(proxy: $proxy, timeout: 'billing', key: $adminKey)->get($endpoint);
            } catch (ConnectionException $exception) {
                $reason = $this->connectionFailureReason($exception);

                $this->logger->error(message: 'Счёт провайдера не получен.', context: [
                    'reason' => $reason->value,
                ]);

                return $reason;
            }

            if ($response->status() !== HttpStatus::HTTP_TOO_MANY_REQUESTS) {
                if (! $response->failed()) {
                    return $response;
                }

                $this->logger->error(message: 'Провайдер ответил ошибкой на запрос счёта.', context: [
                    'reason' => MediaFailureReason::ProviderError->value,
                    'status' => $response->status(),
                ]);

                return MediaFailureReason::ProviderError;
            }

            if ($attempt < self::BILLING_EVENTS_ATTEMPTS) {
                Sleep::for($this->retryAfterSeconds($response))->seconds();
            }
        }

        $this->logger->error(message: 'Провайдер ограничил частоту запросов счёта: попытки исчерпаны.', context: [
            'reason' => MediaFailureReason::ProviderError->value,
            'status' => HttpStatus::HTTP_TOO_MANY_REQUESTS,
        ]);

        return MediaFailureReason::ProviderError;
    }

    /**
     * Пауза перед повтором, названная провайдером. Неназванная и непонятная
     * подменяется собственной: без паузы повтор упёрся бы в тот же отказ.
     */
    private function retryAfterSeconds(Response $response): int
    {
        $retryAfter = $response->header('Retry-After');

        return ctype_digit($retryAfter) && (int) $retryAfter > 0
            ? (int) $retryAfter
            : self::BILLING_EVENTS_RETRY_AFTER_SECONDS;
    }

    /**
     * События счёта страницы: запрос и его стоимость во внутренней единице.
     * Событие без идентификатора запроса или без итоговой суммы сопоставить
     * не с чем, поэтому оно отбрасывается.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<int, MediaBillingEventData>
     */
    private function billingEventsOf(array $payload): array
    {
        $items = $payload['billing_events'] ?? null;

        if (! is_array($items)) {
            return [];
        }

        $events = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $requestId = $this->stringOf(payload: $item, key: 'request_id');
            $nanoUsd = $item['cost_estimate_nano_usd'] ?? null;

            if ($requestId === null || ! is_int($nanoUsd)) {
                continue;
            }

            $events[] = new MediaBillingEventData(
                requestId: $requestId,
                costThousandths: $this->usdPrice->fromNanoUsd($nanoUsd),
            );
        }

        return $events;
    }

    /**
     * Адрес счёта за период. Наружу уходит только период: ни идентификаторов
     * запросов, ни пользователя, ни генерации запрос не несёт.
     */
    private function billingEventsEndpoint(CarbonImmutable $start, CarbonImmutable $end, ?string $cursor): string
    {
        $query = [
            'start='.rawurlencode($start->toIso8601String()),
            'end='.rawurlencode($end->toIso8601String()),
            'limit='.$this->config->integer('fal.billing_events_page_size'),
        ];

        if ($cursor !== null) {
            $query[] = 'cursor='.rawurlencode($cursor);
        }

        return rtrim(string: $this->config->string('fal.platform_url'), characters: '/')
            .'/'
            .ltrim(string: $this->config->string('fal.paths.billing_events'), characters: '/')
            .'?'
            .implode(separator: '&', array: $query);
    }

    /**
     * Модели платформы по коду эндпоинта. Ответ постраничный: пока провайдер
     * сообщает о продолжении, страницы дочитываются, иначе часть перечня
     * выглядела бы пропавшей у провайдера. `null` означает, что каталог
     * остаётся на прежних данных.
     *
     * @param  array<int, string>  $modelCodes
     * @return array<string, array<array-key, mixed>>|null
     */
    private function fetchModels(string $proxy, array $modelCodes): ?array
    {
        $items = [];
        $cursor = null;

        do {
            try {
                $response = $this->request(proxy: $proxy, timeout: 'catalog')
                    ->get($this->platformEndpoint(modelCodes: $modelCodes, cursor: $cursor));
            } catch (ConnectionException $exception) {
                $this->logger->error(message: 'Каталог моделей изображений не получен.', context: [
                    'reason' => $this->connectionFailureReason($exception)->value,
                ]);

                return null;
            }

            if ($response->failed()) {
                $this->logger->error(message: 'Провайдер ответил ошибкой на запрос каталога моделей изображений.', context: [
                    'reason' => MediaFailureReason::ProviderError->value,
                    'status' => $response->status(),
                ]);

                return null;
            }

            $payload = $response->json();
            $payload = is_array($payload) ? $payload : [];

            foreach ($this->modelsOf($payload) as $item) {
                $modelCode = $item['endpoint_id'] ?? $item['id'] ?? null;

                if (is_string($modelCode) && $modelCode !== '') {
                    $items[$modelCode] = $item;
                }
            }

            $cursor = is_string($payload['next_cursor'] ?? null) ? $payload['next_cursor'] : null;
            $hasMore = (bool) ($payload['has_more'] ?? false);
        } while ($hasMore && $cursor !== null);

        return $items;
    }

    /**
     * Цены эндпоинтов по коду модели. Ответ постраничный, как и у каталога.
     * `null` означает, что цены не получены: каталог остаётся на прежних
     * данных — без цены за единицу генерацию посчитать нечем.
     *
     * @param  array<int, string>  $modelCodes
     * @return array<string, MediaModelPriceData>|null
     */
    private function fetchPrices(string $proxy, array $modelCodes): ?array
    {
        $prices = [];
        $cursor = null;

        do {
            try {
                $response = $this->request(proxy: $proxy, timeout: 'catalog')
                    ->get($this->pricingEndpoint(modelCodes: $modelCodes, cursor: $cursor));
            } catch (ConnectionException $exception) {
                $this->logger->error(message: 'Цены моделей изображений не получены.', context: [
                    'reason' => $this->connectionFailureReason($exception)->value,
                ]);

                return null;
            }

            if ($response->failed()) {
                $this->logger->error(message: 'Провайдер ответил ошибкой на запрос цен моделей изображений.', context: [
                    'reason' => MediaFailureReason::ProviderError->value,
                    'status' => $response->status(),
                ]);

                return null;
            }

            $payload = $response->json();
            $payload = is_array($payload) ? $payload : [];

            foreach ($this->modelsOf($payload) as $item) {
                $modelCode = $item['endpoint_id'] ?? $item['id'] ?? null;
                $price = $this->priceOf($item);

                if (is_string($modelCode) && $modelCode !== '' && $price instanceof MediaModelPriceData) {
                    $prices[$modelCode] = $price;
                }
            }

            $cursor = is_string($payload['next_cursor'] ?? null) ? $payload['next_cursor'] : null;
            $hasMore = (bool) ($payload['has_more'] ?? false);
        } while ($hasMore && $cursor !== null);

        return $prices;
    }

    /**
     * Цена эндпоинта за единицу тарификации. Название единицы провайдер меняет
     * сам, поэтому оно переносится строкой как есть; цена приводится
     * к тысячным долям копейки тем же переводом курса, что и цены чат-моделей.
     *
     * @param  array<array-key, mixed>  $item
     */
    private function priceOf(array $item): ?MediaModelPriceData
    {
        $unit = $item['unit'] ?? null;
        $unitPrice = $item['unit_price'] ?? null;

        if (is_int($unitPrice) || is_float($unitPrice)) {
            $unitPrice = (string) $unitPrice;
        }

        if (! is_string($unit) || trim($unit) === '' || ! is_string($unitPrice)) {
            return null;
        }

        $thousandths = $this->usdPrice->toThousandthsOfKopeck($unitPrice);

        return $thousandths === null
            ? null
            : new MediaModelPriceData(billingUnit: trim($unit), unitPrice: $thousandths);
    }

    /**
     * Элементы страницы ответа.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<int, array<array-key, mixed>>
     */
    private function modelsOf(array $payload): array
    {
        foreach (['models', 'prices', 'pricing', 'data', 'items'] as $key) {
            $models = $payload[$key] ?? null;

            if (is_array($models)) {
                return array_values(array_filter(array: $models, callback: static fn (mixed $item): bool => is_array($item)));
            }
        }

        return [];
    }

    /**
     * Тело запроса генерации. Наружу уходят промпт, выбранные значения
     * параметров и содержимое исходного файла — ничего, что связывало бы
     * запрос с пользователем.
     *
     * @return array<string, mixed>
     */
    private function submissionBody(MediaGenerationRequestData $request): array
    {
        $body = ['prompt' => $request->prompt];

        foreach ($request->parameters as $parameter) {
            $body[$parameter->name->value] = $this->parameterValue(parameter: $parameter);
        }

        if ($request->imagesCount > 1) {
            $body[ImageParameter::NumImages->value] = $request->imagesCount;
        }

        if ($request->sourceImage !== null) {
            $dataUri = sprintf(
                'data:%s;base64,%s',
                $request->sourceImage->mimeType,
                base64_encode($request->sourceImage->contents),
            );

            $field = $request->sourceImageField ?? MediaSourceImageField::Single;

            $body[$field->value] = $field === MediaSourceImageField::Multiple ? [$dataUri] : $dataUri;
        }

        return $body;
    }

    /**
     * Значение параметра в форме провайдера. Явную пару сторон он принимает
     * объектом, а не строкой.
     */
    private function parameterValue(ImageGenerationParameterData $parameter): mixed
    {
        if ($parameter->name !== ImageParameter::ImageSize) {
            return $parameter->value;
        }

        if (preg_match(pattern: '/^(\d+)\s*[x×]\s*(\d+)$/i', subject: $parameter->value, matches: $sides) !== 1) {
            return $parameter->value;
        }

        return ['width' => (int) $sides[1], 'height' => (int) $sides[2]];
    }

    /**
     * Изображения результата. Размер провайдера не переносится: он приходит
     * не от каждой модели и не обязан совпадать с заказанным, поэтому
     * фактический размер читается из скачанного файла.
     *
     * @return array<int, MediaImageData>
     */
    private function imagesOf(mixed $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $items = $payload['images'] ?? null;

        if (! is_array($items)) {
            return [];
        }

        $images = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $url = $item['url'] ?? null;

            if (! is_string($url) || $url === '') {
                continue;
            }

            $images[] = new MediaImageData($url);
        }

        return $images;
    }

    /**
     * Состояние запроса из состояния провайдера.
     */
    private function statusOf(?string $status): ?MediaRequestStatus
    {
        if ($status === null) {
            return null;
        }

        return match (mb_strtoupper($status)) {
            'IN_QUEUE' => MediaRequestStatus::Queued,
            'IN_PROGRESS' => MediaRequestStatus::Running,
            'COMPLETED', 'OK' => MediaRequestStatus::Completed,
            default => null,
        };
    }

    /**
     * Запрос к провайдеру. Без явного ключа идёт ключ генерации: платформенное
     * API счёта требует отдельного ключа с правами Admin.
     */
    private function request(string $proxy, string $timeout, ?string $key = null): PendingRequest
    {
        return $this->http
            ->withHeaders(['Authorization' => 'Key '.($key ?? $this->config->string('fal.key'))])
            ->acceptJson()
            ->timeout($this->config->integer('fal.timeouts.'.$timeout))
            ->withOptions(['proxy' => $proxy]);
    }

    /**
     * Адрес прокси или `null`, если он не задан: прямые обращения к провайдеру
     * запрещены, поэтому без прокси запрос не уходит вовсе.
     */
    private function proxy(): ?string
    {
        $proxy = trim($this->config->string('fal.proxy'));

        return $proxy === '' ? null : $proxy;
    }

    /**
     * Ключ платформенного API или `null`, если он не задан: ключом генерации
     * счёт не читается, поэтому без своего ключа запрос не уходит вовсе.
     */
    private function adminKey(): ?string
    {
        $adminKey = trim($this->config->string('fal.admin_key'));

        return $adminKey === '' ? null : $adminKey;
    }

    /**
     * Адрес платформы. Коды эндпоинтов уходят повторяющимся параметром запроса:
     * так их принимает провайдер. Курсор продолжает постраничный ответ.
     *
     * @param  array<int, string>  $modelCodes
     */
    private function platformEndpoint(array $modelCodes, ?string $cursor): string
    {
        $query = array_map(
            static fn (string $modelCode): string => 'endpoint_id='.rawurlencode($modelCode),
            $modelCodes,
        );

        $query[] = 'expand=openapi-3.0';

        if ($cursor !== null) {
            $query[] = 'cursor='.rawurlencode($cursor);
        }

        return rtrim(string: $this->config->string('fal.platform_url'), characters: '/')
            .'/'
            .ltrim(string: $this->config->string('fal.paths.models'), characters: '/')
            .'?'
            .implode(separator: '&', array: $query);
    }

    /**
     * Адрес цен эндпоинтов. Ключ, прокси, таймаут и разбор ошибок — те же,
     * что у запроса метаданных: это то же платформенное API.
     *
     * @param  array<int, string>  $modelCodes
     */
    private function pricingEndpoint(array $modelCodes, ?string $cursor): string
    {
        $query = array_map(
            static fn (string $modelCode): string => 'endpoint_id='.rawurlencode($modelCode),
            $modelCodes,
        );

        if ($cursor !== null) {
            $query[] = 'cursor='.rawurlencode($cursor);
        }

        return rtrim(string: $this->config->string('fal.platform_url'), characters: '/')
            .'/'
            .ltrim(string: $this->config->string('fal.paths.pricing'), characters: '/')
            .'?'
            .implode(separator: '&', array: $query);
    }

    private function queueEndpoint(string $modelCode): string
    {
        return rtrim(string: $this->config->string('fal.queue_url'), characters: '/')
            .'/'
            .ltrim(string: $modelCode, characters: '/');
    }

    /**
     * Адрес поставленного запроса: по нему читаются его состояние и результат.
     * Провайдер адресует запрос владельцем и приложением — первыми двумя
     * сегментами кода модели, — а подпуть режима здесь не принимает и отвечает
     * отказом, хотя саму постановку в очередь принимает по полному коду.
     */
    private function queueRequestEndpoint(string $modelCode, string $requestId): string
    {
        $segments = array_slice(
            array: explode(separator: '/', string: ltrim(string: $modelCode, characters: '/')),
            offset: 0,
            length: 2,
        );

        return rtrim(string: $this->config->string('fal.queue_url'), characters: '/')
            .'/'
            .implode(separator: '/', array: $segments)
            .'/requests/'
            .rawurlencode($requestId);
    }

    private function stringOf(mixed $payload, string $key): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        $value = $payload[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Истёкший срок ожидания и недоступность прокси приходят одним типом
     * исключения, а различает их только текст сообщения транспорта.
     */
    private function connectionFailureReason(ConnectionException $exception): MediaFailureReason
    {
        $message = mb_strtolower($exception->getMessage());

        return str_contains(haystack: $message, needle: 'timed out') || str_contains(haystack: $message, needle: 'timeout')
            ? MediaFailureReason::Timeout
            : MediaFailureReason::ProxyUnavailable;
    }
}

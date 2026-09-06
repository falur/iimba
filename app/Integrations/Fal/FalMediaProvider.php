<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

use App\Data\Image\ImageGenerationParameterData;
use App\Data\Provider\ImageModelCatalogData;
use App\Data\Provider\MediaGenerationRequestData;
use App\Data\Provider\MediaImageData;
use App\Data\Provider\MediaResultData;
use App\Data\Provider\MediaStatusData;
use App\Data\Provider\MediaSubmissionData;
use App\Enums\ImageParameter;
use App\Enums\MediaFailureReason;
use App\Enums\MediaRequestStatus;
use App\Enums\MediaSourceImageField;
use App\Integrations\Contracts\MediaProvider;
use Illuminate\Config\Repository as Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Psr\Log\LoggerInterface;

/**
 * Реализация контракта медиа для fal. Единственное место, знающее о его
 * протоколе, путях и единицах. Наружу уходят только промпт, значения параметров
 * и содержимое исходного файла: ни идентификатора пользователя, ни генерации,
 * ни сведений о балансе в запросе нет. Webhook не используется — приложение
 * само опрашивает очередь.
 */
final class FalMediaProvider implements MediaProvider
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
        private readonly FalImageModelCatalog $catalog,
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

            $batchCatalog = $this->catalog->fromItems(items: $items, modelCodes: $batch);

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
                ->get($this->queueEndpoint($modelCode).'/requests/'.rawurlencode($requestId).'/status');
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
                ->get($this->queueEndpoint($modelCode).'/requests/'.rawurlencode($requestId));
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
     * Элементы страницы ответа.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<int, array<array-key, mixed>>
     */
    private function modelsOf(array $payload): array
    {
        foreach (['models', 'data', 'items'] as $key) {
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
     * Изображения результата с их фактическими размерами.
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
            $width = $item['width'] ?? null;
            $height = $item['height'] ?? null;

            if (! is_string($url) || $url === '' || ! is_int($width) || ! is_int($height) || $width < 1 || $height < 1) {
                continue;
            }

            $images[] = new MediaImageData(url: $url, width: $width, height: $height);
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

    private function request(string $proxy, string $timeout): PendingRequest
    {
        return $this->http
            ->withHeaders(['Authorization' => 'Key '.$this->config->string('fal.key')])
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

    private function queueEndpoint(string $modelCode): string
    {
        return rtrim(string: $this->config->string('fal.queue_url'), characters: '/')
            .'/'
            .ltrim(string: $modelCode, characters: '/');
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

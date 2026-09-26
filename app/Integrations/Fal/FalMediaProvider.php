<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

use App\Data\Provider\AudioModelCatalogData;
use App\Data\Provider\ImageModelCatalogData;
use App\Data\Provider\MediaBillingEventData;
use App\Data\Provider\MediaBillingEventsData;
use App\Data\Provider\MediaDownloadData;
use App\Data\Provider\MediaFileData;
use App\Data\Provider\MediaGenerationRequestData;
use App\Data\Provider\MediaModelPriceData;
use App\Data\Provider\MediaParameterData;
use App\Data\Provider\MediaPreparationResultData;
use App\Data\Provider\MediaPreparationStepData;
use App\Data\Provider\MediaResultData;
use App\Data\Provider\MediaSourceFileData;
use App\Data\Provider\MediaStatusData;
use App\Data\Provider\MediaSubmissionData;
use App\Data\Provider\VideoModelCatalogData;
use App\Enums\MediaFailureReason;
use App\Enums\MediaParameterForm;
use App\Enums\MediaRequestStatus;
use App\Enums\MediaSourceFileField;
use App\Integrations\Contracts\MediaProvider;
use App\Support\UsdPrice;
use Carbon\CarbonImmutable;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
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

    /**
     * След проверки содержимого в теле отказа. Провайдер называет её
     * в разных полях и у разных моделей по-разному, но сам оборот
     * `content_policy` присутствует во всех виденных ответах.
     */
    private const string CONTENT_POLICY_MARKER = 'content_policy';

    /**
     * Хранилище, в которое загружается исходный файл: провайдер держит
     * несколько поколений и выбирает поколение параметром запроса.
     */
    private const string UPLOAD_STORAGE_TYPE = 'fal-cdn-v3';

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly Application $application,
        private readonly LoggerInterface $logger,
        private readonly FalImageModelCatalog $imageCatalog,
        private readonly FalVideoModelCatalog $videoCatalog,
        private readonly FalAudioModelCatalog $audioCatalog,
        private readonly UsdPrice $usdPrice,
    ) {}

    public function imageModelDescriptions(array $modelCodes): ImageModelCatalogData
    {
        $proxy = $this->proxy();

        if ($proxy === null && $this->isProxyRequired()) {
            $this->logger->error(message: 'Каталог моделей не запрошен: прокси к провайдеру не задан.', context: [
                'reason' => MediaFailureReason::ProxyUnavailable->value,
            ]);

            return ImageModelCatalogData::unavailable();
        }

        $descriptions = [];
        $missingModelCodes = [];
        $unsupportedModelCodes = [];

        foreach ($this->batchesOf($modelCodes) as $modelCodesBatch) {
            $batch = $this->fetchBatch(proxy: $proxy, modelCodes: $modelCodesBatch);

            if (! $batch instanceof FalCatalogBatch) {
                return ImageModelCatalogData::unavailable();
            }

            $batchCatalog = $this->imageCatalog->fromItems(
                items: $batch->items,
                prices: $batch->prices,
                modelCodes: $modelCodesBatch,
            );

            $descriptions = array_merge($descriptions, $batchCatalog->descriptions);
            $missingModelCodes = array_merge($missingModelCodes, $batchCatalog->missingModelCodes);
            $unsupportedModelCodes = array_merge($unsupportedModelCodes, $batchCatalog->unsupportedModelCodes);
        }

        $this->reportUnsupported($unsupportedModelCodes);

        return ImageModelCatalogData::available(
            descriptions: $descriptions,
            missingModelCodes: $missingModelCodes,
            unsupportedModelCodes: $unsupportedModelCodes,
        );
    }

    public function videoModelDescriptions(array $modelCodes): VideoModelCatalogData
    {
        $proxy = $this->proxy();

        if ($proxy === null && $this->isProxyRequired()) {
            $this->logger->error(message: 'Каталог моделей не запрошен: прокси к провайдеру не задан.', context: [
                'reason' => MediaFailureReason::ProxyUnavailable->value,
            ]);

            return VideoModelCatalogData::unavailable();
        }

        $descriptions = [];
        $missingModelCodes = [];
        $unsupportedModelCodes = [];

        foreach ($this->batchesOf($modelCodes) as $modelCodesBatch) {
            $batch = $this->fetchBatch(proxy: $proxy, modelCodes: $modelCodesBatch);

            if (! $batch instanceof FalCatalogBatch) {
                return VideoModelCatalogData::unavailable();
            }

            $batchCatalog = $this->videoCatalog->fromItems(
                items: $batch->items,
                prices: $batch->prices,
                modelCodes: $modelCodesBatch,
            );

            $descriptions = array_merge($descriptions, $batchCatalog->descriptions);
            $missingModelCodes = array_merge($missingModelCodes, $batchCatalog->missingModelCodes);
            $unsupportedModelCodes = array_merge($unsupportedModelCodes, $batchCatalog->unsupportedModelCodes);
        }

        $this->reportUnsupported($unsupportedModelCodes);

        return VideoModelCatalogData::available(
            descriptions: $descriptions,
            missingModelCodes: $missingModelCodes,
            unsupportedModelCodes: $unsupportedModelCodes,
        );
    }

    public function audioModelDescriptions(array $modelCodes): AudioModelCatalogData
    {
        $proxy = $this->proxy();

        if ($proxy === null && $this->isProxyRequired()) {
            $this->logger->error(message: 'Каталог моделей не запрошен: прокси к провайдеру не задан.', context: [
                'reason' => MediaFailureReason::ProxyUnavailable->value,
            ]);

            return AudioModelCatalogData::unavailable();
        }

        $descriptions = [];
        $missingModelCodes = [];
        $unsupportedModelCodes = [];

        foreach ($this->batchesOf($modelCodes) as $modelCodesBatch) {
            $batch = $this->fetchBatch(proxy: $proxy, modelCodes: $modelCodesBatch);

            if (! $batch instanceof FalCatalogBatch) {
                return AudioModelCatalogData::unavailable();
            }

            $batchCatalog = $this->audioCatalog->fromItems(
                items: $batch->items,
                prices: $batch->prices,
                modelCodes: $modelCodesBatch,
            );

            $descriptions = array_merge($descriptions, $batchCatalog->descriptions);
            $missingModelCodes = array_merge($missingModelCodes, $batchCatalog->missingModelCodes);
            $unsupportedModelCodes = array_merge($unsupportedModelCodes, $batchCatalog->unsupportedModelCodes);
        }

        $this->reportUnsupported($unsupportedModelCodes);

        return AudioModelCatalogData::available(
            descriptions: $descriptions,
            missingModelCodes: $missingModelCodes,
            unsupportedModelCodes: $unsupportedModelCodes,
        );
    }

    /**
     * Коды перечня порциями: за один запрос метаданных и цен провайдер
     * принимает ограниченное их число.
     *
     * @param  array<int, string>  $modelCodes
     * @return array<int, array<int, string>>
     */
    private function batchesOf(array $modelCodes): array
    {
        return array_chunk(array: $modelCodes, length: max(1, $this->config->integer('fal.catalog_batch_size')));
    }

    /**
     * Метаданные и цены одной порции кодов. `null` — провайдер недоступен:
     * каталог остаётся на прежних данных.
     *
     * @param  array<int, string>  $modelCodes
     */
    private function fetchBatch(?string $proxy, array $modelCodes): ?FalCatalogBatch
    {
        $items = $this->fetchModels(proxy: $proxy, modelCodes: $modelCodes);

        if ($items === null) {
            return null;
        }

        $prices = $this->fetchPrices(proxy: $proxy, modelCodes: $modelCodes);

        return $prices === null ? null : new FalCatalogBatch(items: $items, prices: $prices);
    }

    /**
     * Коды перечня, которые приложение считать не умеет: запись по ним
     * не создаётся, и об этом нужно знать.
     *
     * @param  array<int, string>  $modelCodes
     */
    private function reportUnsupported(array $modelCodes): void
    {
        if ($modelCodes === []) {
            return;
        }

        $this->logger->error(message: 'Модели перечня не поддерживаются приложением и в каталог не импортированы.', context: [
            'model_codes' => $modelCodes,
        ]);
    }

    public function submitGeneration(MediaGenerationRequestData $request): MediaSubmissionData
    {
        $proxy = $this->proxy();

        if ($proxy === null && $this->isProxyRequired()) {
            $this->logger->error(message: 'Генерация не поставлена в очередь: прокси к провайдеру не задан.', context: [
                'reason' => MediaFailureReason::ProxyUnavailable->value,
            ]);

            return MediaSubmissionData::failed(MediaFailureReason::ProxyUnavailable);
        }

        $preparation = $request->preparation;
        $prepared = null;

        if ($preparation instanceof MediaPreparationStepData) {
            $prepared = $this->prepare(request: $request, preparation: $preparation, proxy: $proxy);

            if ($prepared instanceof MediaFailureReason) {
                return MediaSubmissionData::failed($prepared);
            }
        }

        $preparedValue = $prepared?->value;
        $sourceFileUrl = null;

        if ($request->uploadsSourceFile && $request->sourceFile instanceof MediaSourceFileData) {
            $uploaded = $this->uploadSourceFile(sourceFile: $request->sourceFile, proxy: $proxy);

            if ($uploaded instanceof MediaFailureReason) {
                return MediaSubmissionData::failed($uploaded);
            }

            $sourceFileUrl = $uploaded;
        }

        try {
            $response = $this->request(proxy: $proxy, timeout: 'submit')->post(
                url: $this->queueEndpoint($request->modelCode),
                data: $this->submissionBody(
                    request: $request,
                    preparedValue: $preparedValue,
                    sourceFileUrl: $sourceFileUrl,
                ),
            );
        } catch (ConnectionException $exception) {
            $reason = $this->connectionFailureReason($exception);

            $this->logger->error(message: 'Постановка генерации в очередь не выполнена.', context: [
                'reason' => $reason->value,
            ]);

            return MediaSubmissionData::failed($reason);
        }

        if ($response->failed()) {
            $reason = $this->responseFailureReason($response);

            $this->logger->error(message: 'Провайдер отказал в постановке генерации в очередь.', context: [
                'reason' => $reason->value,
                'status' => $response->status(),
                'model_code' => $request->modelCode,
            ]);

            return MediaSubmissionData::failed($reason);
        }

        $requestId = $this->stringOf(payload: $response->json(), key: 'request_id');

        if ($requestId === null) {
            $this->logger->error(message: 'Провайдер не вернул идентификатор запроса генерации.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
                'model_code' => $request->modelCode,
            ]);

            return MediaSubmissionData::failed(MediaFailureReason::ProviderError);
        }

        return MediaSubmissionData::submitted(
            requestId: $requestId,
            preparationRequestId: $prepared?->requestId,
        );
    }

    /**
     * Загрузить исходный файл в хранилище провайдера и вернуть выданный им
     * адрес. Так файл получают модели, не принимающие содержимое ссылкой
     * `data:`: у одних поле объявлено адресом с пределом длины, в который
     * содержимое не помещается, другие читают файл сетевым запросом
     * и такой ссылки не понимают вовсе.
     *
     * Загрузка идёт в два обращения, как её делают клиенты провайдера:
     * первое просит адрес и получает вместе с ним будущий адрес файла,
     * второе кладёт по нему содержимое. Второе обращение идёт без ключа —
     * выданный адрес подписан сам, — но через тот же прокси.
     *
     * Наружу уходят содержимое и тип файла. Имя собирается из типа: имени
     * файла пользователя и адреса своего хранилища провайдер не получает
     * и здесь.
     */
    private function uploadSourceFile(MediaSourceFileData $sourceFile, ?string $proxy): string|MediaFailureReason
    {
        try {
            $response = $this->request(proxy: $proxy, timeout: 'submit')->post(
                url: $this->uploadEndpoint(),
                data: [
                    'content_type' => $sourceFile->mimeType,
                    'file_name' => $this->uploadFileName($sourceFile->mimeType),
                ],
            );
        } catch (ConnectionException $exception) {
            $reason = $this->connectionFailureReason($exception);

            $this->logger->error(message: 'Загрузка исходного файла в хранилище провайдера не начата.', context: [
                'reason' => $reason->value,
            ]);

            return $reason;
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Провайдер отказал в загрузке исходного файла.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
                'status' => $response->status(),
            ]);

            return MediaFailureReason::ProviderError;
        }

        $payload = $response->json();
        $uploadUrl = $this->stringOf(payload: $payload, key: 'upload_url');
        $fileUrl = $this->stringOf(payload: $payload, key: 'file_url');

        if ($uploadUrl === null || $fileUrl === null) {
            $this->logger->error(message: 'Провайдер не вернул адресов загрузки исходного файла.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
            ]);

            return MediaFailureReason::ProviderError;
        }

        $sent = $this->putSourceFile(uploadUrl: $uploadUrl, sourceFile: $sourceFile, proxy: $proxy);

        return $sent instanceof MediaFailureReason ? $sent : $fileUrl;
    }

    /**
     * Положить содержимое по выданному адресу. Ключ провайдера здесь
     * не нужен: адрес подписан и живёт недолго.
     */
    private function putSourceFile(
        string $uploadUrl,
        MediaSourceFileData $sourceFile,
        ?string $proxy,
    ): ?MediaFailureReason {
        $request = $this->http
            ->timeout($this->config->integer('fal.timeouts.upload'))
            ->withBody(content: $sourceFile->contents, contentType: $sourceFile->mimeType);

        try {
            $response = ($proxy === null ? $request : $request->withOptions(['proxy' => $proxy]))->put($uploadUrl);
        } catch (ConnectionException $exception) {
            $reason = $this->connectionFailureReason($exception);

            $this->logger->error(message: 'Исходный файл не загружен в хранилище провайдера.', context: [
                'reason' => $reason->value,
            ]);

            return $reason;
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Хранилище провайдера не приняло исходный файл.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
                'status' => $response->status(),
            ]);

            return MediaFailureReason::ProviderError;
        }

        return null;
    }

    /**
     * Имя загружаемого файла: слово без смысла и расширение по типу
     * содержимого. Имени, которое дал файлу пользователь, провайдер
     * не получает, а расширение нужно — часть моделей узнаёт формат
     * записи по нему.
     */
    private function uploadFileName(string $mimeType): string
    {
        $extension = match ($mimeType) {
            'audio/mpeg', 'audio/mp3' => 'mp3',
            'audio/wav', 'audio/wave', 'audio/x-wav' => 'wav',
            'audio/mp4', 'audio/m4a', 'audio/x-m4a' => 'm4a',
            'audio/ogg', 'application/ogg' => 'ogg',
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'bin',
        };

        return 'source.'.$extension;
    }

    /**
     * Выполнить подготовительную ступень и вернуть её результат — значение,
     * которое подставляется в основной запрос, вместе с идентификатором её
     * запроса. Ступень ставится в ту же очередь провайдера и дожидается
     * готовности здесь же: обе ступени принадлежат одной генерации,
     * и промежуточный файл приложением не хранится.
     *
     * Идентификатор ступени наружу нужен: провайдер выставляет за неё
     * отдельный счёт, и без него сверка увидела бы только половину
     * фактической себестоимости генерации.
     *
     * Ожидание ограничено сроком из настроек: не дождавшись, слой отвечает
     * отказом, а не оставляет задачу запуска умирать на нём. Отказ ступени
     * означает отказ всего запроса — второго обращения не происходит.
     */
    private function prepare(
        MediaGenerationRequestData $request,
        MediaPreparationStepData $preparation,
        ?string $proxy,
    ): MediaPreparationResultData|MediaFailureReason {
        $sourceFile = $request->sourceFile;

        if (! $sourceFile instanceof MediaSourceFileData) {
            $this->logger->error(message: 'Подготовительная ступень не выполнена: исходный файл не передан.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
            ]);

            return MediaFailureReason::ProviderError;
        }

        try {
            $response = $this->request(proxy: $proxy, timeout: 'submit')->post(
                url: $this->queueEndpoint($preparation->modelCode),
                data: [$preparation->sourceFileField->value => $this->dataUri($sourceFile)],
            );
        } catch (ConnectionException $exception) {
            $reason = $this->connectionFailureReason($exception);

            $this->logger->error(message: 'Подготовительная ступень не поставлена в очередь.', context: [
                'reason' => $reason->value,
            ]);

            return $reason;
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Провайдер отказал в постановке подготовительной ступени.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
                'status' => $response->status(),
            ]);

            return MediaFailureReason::ProviderError;
        }

        $requestId = $this->stringOf(payload: $response->json(), key: 'request_id');

        if ($requestId === null) {
            $this->logger->error(message: 'Провайдер не вернул идентификатор подготовительной ступени.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
            ]);

            return MediaFailureReason::ProviderError;
        }

        $awaited = $this->awaitPreparation(modelCode: $preparation->modelCode, requestId: $requestId);

        if ($awaited instanceof MediaFailureReason) {
            return $awaited;
        }

        $result = $this->requestResult(modelCode: $preparation->modelCode, requestId: $requestId);
        $file = $result->files[0] ?? null;

        if (! $result->isCompleted || ! $file instanceof MediaFileData) {
            $this->logger->error(message: 'Подготовительная ступень не вернула результата.', context: [
                'reason' => ($result->failureReason ?? MediaFailureReason::ProviderError)->value,
            ]);

            return $result->failureReason ?? MediaFailureReason::ProviderError;
        }

        return new MediaPreparationResultData(value: $file->url, requestId: $requestId);
    }

    /**
     * Дождаться готовности подготовительной ступени. Отказ провайдера
     * и истёкший срок ожидания одинаково останавливают запрос: генерация
     * завершится отказом с полным возвратом удержания.
     */
    private function awaitPreparation(string $modelCode, string $requestId): ?MediaFailureReason
    {
        $interval = max(1, $this->config->integer('fal.preparation.interval'));
        $deadline = now()->addSeconds(max($interval, $this->config->integer('fal.preparation.timeout')));

        while (true) {
            $status = $this->requestStatus(modelCode: $modelCode, requestId: $requestId);

            if (! $status->isKnown) {
                return $status->failureReason ?? MediaFailureReason::ProviderError;
            }

            if ($status->status?->isCompleted() === true) {
                return null;
            }

            if (now()->addSeconds($interval)->greaterThan($deadline)) {
                $this->logger->error(message: 'Подготовительная ступень не завершилась за отведённый срок.', context: [
                    'reason' => MediaFailureReason::Timeout->value,
                ]);

                return MediaFailureReason::Timeout;
            }

            Sleep::sleep($interval);
        }
    }

    public function requestStatus(string $modelCode, string $requestId): MediaStatusData
    {
        $proxy = $this->proxy();

        if ($proxy === null && $this->isProxyRequired()) {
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

            $this->logger->warning(message: 'Опрос статуса генерации не выполнен.', context: [
                'reason' => $reason->value,
                'message' => $exception->getMessage(),
            ]);

            return MediaStatusData::failed($reason);
        }

        if ($response->failed()) {
            $reason = $this->responseFailureReason($response);

            $this->logger->error(message: 'Провайдер ответил ошибкой на опрос статуса генерации.', context: [
                'reason' => $reason->value,
                'status' => $response->status(),
                'model_code' => $modelCode,
                'request_id' => $requestId,
            ]);

            return MediaStatusData::failed($reason);
        }

        $status = $this->statusOf($this->stringOf(payload: $response->json(), key: 'status'));

        if (! $status instanceof MediaRequestStatus) {
            $this->logger->error(message: 'Провайдер вернул неизвестное состояние запроса генерации.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
                'model_code' => $modelCode,
                'request_id' => $requestId,
            ]);

            return MediaStatusData::failed(MediaFailureReason::ProviderError);
        }

        return MediaStatusData::of($status);
    }

    public function requestResult(string $modelCode, string $requestId): MediaResultData
    {
        $proxy = $this->proxy();

        if ($proxy === null && $this->isProxyRequired()) {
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

            $this->logger->warning(message: 'Результат генерации не получен.', context: [
                'reason' => $reason->value,
                'message' => $exception->getMessage(),
            ]);

            return MediaResultData::failed($reason);
        }

        if ($response->failed()) {
            $reason = $this->responseFailureReason($response);

            $this->logger->error(message: 'Провайдер ответил ошибкой на запрос результата генерации.', context: [
                'reason' => $reason->value,
                'status' => $response->status(),
                'model_code' => $modelCode,
                'request_id' => $requestId,
            ]);

            return MediaResultData::failed($reason);
        }

        $payload = $response->json();
        $files = $this->filesOf($payload);

        if ($files !== []) {
            return MediaResultData::completed($files);
        }

        $text = $this->textOf($payload);

        if ($text !== null) {
            return MediaResultData::completedWithText($text);
        }

        $this->logger->error(message: 'Провайдер вернул результат генерации без файлов и без текста.', context: [
            'reason' => MediaFailureReason::ProviderError->value,
            'model_code' => $modelCode,
            'request_id' => $requestId,
        ]);

        return MediaResultData::failed(MediaFailureReason::ProviderError);
    }

    public function downloadFile(string $url, ?int $timeoutSeconds = null): MediaDownloadData
    {
        $proxy = $this->proxy();

        if ($proxy === null && $this->isProxyRequired()) {
            $this->logger->error(message: 'Файл результата не скачан: прокси к провайдеру не задан.', context: [
                'reason' => MediaFailureReason::ProxyUnavailable->value,
            ]);

            return MediaDownloadData::failed(MediaFailureReason::ProxyUnavailable);
        }

        $path = $this->temporaryPath();

        if ($path === null) {
            return MediaDownloadData::failed(MediaFailureReason::ProviderError);
        }

        $request = $this->http
            ->timeout($timeoutSeconds ?? $this->config->integer('fal.timeouts.download'))
            ->sink($path);

        try {
            $response = ($proxy === null ? $request : $request->withOptions(['proxy' => $proxy]))->get($url);
        } catch (ConnectionException $exception) {
            $reason = $this->connectionFailureReason($exception);

            $this->logger->warning(message: 'Файл результата не скачан.', context: [
                'reason' => $reason->value,
                'message' => $exception->getMessage(),
            ]);

            return $this->discard(path: $path, reason: $reason);
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Хранилище провайдера ответило ошибкой на скачивание файла.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
                'status' => $response->status(),
            ]);

            return $this->discard(path: $path, reason: MediaFailureReason::ProviderError);
        }

        clearstatcache(clear_realpath_cache: false, filename: $path);
        $size = filesize($path);

        if ($size === false || $size === 0) {
            $this->logger->error(message: 'Скачанный файл результата оказался пустым.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
            ]);

            return $this->discard(path: $path, reason: MediaFailureReason::ProviderError);
        }

        return MediaDownloadData::downloaded($path);
    }

    /**
     * Пустой временный файл под скачиваемый результат или `null`, если завести
     * его не удалось.
     */
    private function temporaryPath(): ?string
    {
        $path = tempnam(directory: sys_get_temp_dir(), prefix: 'fal-media-');

        if ($path === false) {
            $this->logger->error(message: 'Файл результата не скачан: временный файл не создан.', context: [
                'reason' => MediaFailureReason::ProviderError->value,
            ]);

            return null;
        }

        return $path;
    }

    /**
     * Убрать недоскачанный временный файл: наружу уходит только причина отказа,
     * и обрывок ответа никому не нужен.
     */
    private function discard(string $path, MediaFailureReason $reason): MediaDownloadData
    {
        @unlink($path);

        return MediaDownloadData::failed($reason);
    }

    public function billingEvents(CarbonImmutable $start, CarbonImmutable $end): MediaBillingEventsData
    {
        $proxy = $this->proxy();

        if ($proxy === null && $this->isProxyRequired()) {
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
    private function requestBillingEventsPage(?string $proxy, string $adminKey, string $endpoint): Response|MediaFailureReason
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
    private function fetchModels(?string $proxy, array $modelCodes): ?array
    {
        $items = [];
        $cursor = null;

        do {
            try {
                $response = $this->request(proxy: $proxy, timeout: 'catalog')
                    ->get($this->platformEndpoint(modelCodes: $modelCodes, cursor: $cursor));
            } catch (ConnectionException $exception) {
                $this->logger->error(message: 'Каталог моделей не получен.', context: [
                    'reason' => $this->connectionFailureReason($exception)->value,
                ]);

                return null;
            }

            if ($response->failed()) {
                $this->logger->error(message: 'Провайдер ответил ошибкой на запрос каталога моделей.', context: [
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
    private function fetchPrices(?string $proxy, array $modelCodes): ?array
    {
        $prices = [];
        $cursor = null;

        do {
            try {
                $response = $this->request(proxy: $proxy, timeout: 'catalog')
                    ->get($this->pricingEndpoint(modelCodes: $modelCodes, cursor: $cursor));
            } catch (ConnectionException $exception) {
                $this->logger->error(message: 'Цены моделей не получены.', context: [
                    'reason' => $this->connectionFailureReason($exception)->value,
                ]);

                return null;
            }

            if ($response->failed()) {
                $this->logger->error(message: 'Провайдер ответил ошибкой на запрос цен моделей.', context: [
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
     * запрос с пользователем. Загруженный в хранилище провайдера файл
     * приходит сюда своим адресом и подставляется вместо содержимого.
     *
     * @return array<string, mixed>
     */
    private function submissionBody(
        MediaGenerationRequestData $request,
        ?string $preparedValue = null,
        ?string $sourceFileUrl = null,
    ): array {
        $body = $request->prompt === ''
            ? []
            : $this->assigned(body: [], path: $request->promptField, value: $request->prompt);

        foreach ($request->parameters as $parameter) {
            $body = $this->assigned(
                body: $body,
                path: $parameter->name,
                value: $this->parameterValue($parameter),
            );
        }

        $preparation = $request->preparation;

        if ($preparation instanceof MediaPreparationStepData) {
            return $preparedValue === null
                ? $body
                : $this->assigned(body: $body, path: $preparation->resultField, value: $preparedValue);
        }

        if ($request->sourceFile !== null) {
            $field = $request->sourceFileField ?? MediaSourceFileField::ImageUrl;
            $value = $sourceFileUrl ?? $this->dataUri($request->sourceFile);

            $body[$field->value] = $field->isList() ? [$value] : $value;
        }

        return $body;
    }

    /**
     * Содержимое исходного файла строкой запроса. Наружу уходит только оно:
     * ни имени файла, ни адреса хранилища провайдер не получает.
     */
    private function dataUri(MediaSourceFileData $sourceFile): string
    {
        return sprintf('data:%s;base64,%s', $sourceFile->mimeType, base64_encode($sourceFile->contents));
    }

    /**
     * Тело запроса с назначенным значением. Имя поля бывает путём с точкой:
     * часть значений провайдер принимает вложенным объектом, и путь
     * раскладывается в него при сборке.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function assigned(array $body, string $path, mixed $value): array
    {
        $segments = explode(separator: '.', string: $path);
        $field = array_shift($segments);

        if ($segments === []) {
            $body[$field] = $value;

            return $body;
        }

        $body[$field] = $this->assigned(
            body: $this->nestedObjectAt(body: $body, field: $field),
            path: implode(separator: '.', array: $segments),
            value: $value,
        );

        return $body;
    }

    /**
     * Уже собранный вложенный объект этого поля. Числовых ключей в теле
     * запроса не бывает: имя поля провайдера — всегда строка.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function nestedObjectAt(array $body, string $field): array
    {
        $existing = $body[$field] ?? null;
        $nested = [];

        if (is_array($existing)) {
            foreach ($existing as $key => $item) {
                if (is_string($key)) {
                    $nested[$key] = $item;
                }
            }
        }

        return $nested;
    }

    /**
     * Значение параметра в форме провайдера. Схема входа ждёт собственного
     * типа: пару сторон — объектом, признак — булевым, число — числом.
     * Названную домном форму реализация применяет как есть, а `Auto` выводит
     * из самого значения.
     */
    private function parameterValue(MediaParameterData $parameter): mixed
    {
        return match ($parameter->form) {
            MediaParameterForm::Text => $parameter->value,
            MediaParameterForm::Number => (int) $parameter->value,
            MediaParameterForm::Flag => $parameter->value === 'true',
            MediaParameterForm::ListOfText => $this->listValue($parameter->value),
            MediaParameterForm::Auto => $this->guessedParameterValue($parameter->value),
        };
    }

    /**
     * Список строк из значения, перечисляющего элементы через запятую.
     * Пробелы вокруг элементов провайдеру не нужны, а пустых элементов
     * в перечне не бывает.
     *
     * @return array<int, string>
     */
    private function listValue(string $value): array
    {
        return array_values(array_filter(
            array: array_map(callback: trim(...), array: explode(separator: ',', string: $value)),
            callback: static fn (string $item): bool => $item !== '',
        ));
    }

    /**
     * Форма значения, выведенная из самого значения: домен её не назвал.
     */
    private function guessedParameterValue(string $value): mixed
    {
        if (preg_match(pattern: '/^(\d+)\s*[x×]\s*(\d+)$/i', subject: $value, matches: $sides) === 1) {
            return ['width' => (int) $sides[1], 'height' => (int) $sides[2]];
        }

        return match (true) {
            $value === 'true' => true,
            $value === 'false' => false,
            ctype_digit($value) => (int) $value,
            default => $value,
        };
    }

    /**
     * Файлы результата. Размера и длительности провайдера здесь нет: он отдаёт
     * их не от каждой модели и не обязан совпадать с заказанным, поэтому
     * величины, входящие в цену, домен берёт сам. Модели изображений отдают
     * список под ключом `images`, модели видео и аудио — единственный файл
     * своим ключом, а разделение записи на дорожки — по файлу на каждый
     * из своих ключей; читаются все три вида ответа.
     *
     * @return array<int, MediaFileData>
     */
    private function filesOf(mixed $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $items = $payload['images'] ?? null;

        if (! is_array($items)) {
            $items = $this->singleFileOf($payload);
        }

        if ($items === []) {
            return $this->namedFilesOf($payload);
        }

        $files = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $url = $item['url'] ?? null;

            if (! is_string($url) || $url === '') {
                continue;
            }

            $files[] = new MediaFileData($url);
        }

        return $files;
    }

    /**
     * Файлы, названные собственными ключами ответа: так приходят дорожки
     * разделённой записи. Имя уходит наверх вместе с адресом — по нему
     * пользователь и узнаёт, что перед ним.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<int, MediaFileData>
     */
    private function namedFilesOf(array $payload): array
    {
        $files = [];

        foreach ($payload as $name => $item) {
            if (! is_string($name) || ! is_array($item)) {
                continue;
            }

            $url = $item['url'] ?? null;

            if (is_string($url) && $url !== '') {
                $files[] = new MediaFileData(url: $url, name: $name);
            }
        }

        return $files;
    }

    /**
     * Текст результата. Им отвечают модели расшифровки речи: файла у такого
     * ответа нет. Дальше сплошного текста ответ не разбирается — разбивку
     * по говорящим, таймкоды и отметки звуковых событий часть моделей шлёт
     * рядом, и они остаются формой конкретной модели, а не частью контракта.
     *
     * Ключ у текста зависит от модели, и `output` читается после остальных:
     * так называет расшифровку часть моделей, а у прочих под этим ключом
     * лежит что угодно.
     */
    private function textOf(mixed $payload): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        foreach (['text', 'transcript', 'transcription', 'output'] as $key) {
            $value = $payload[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * Файл результата, названный своим ключом. Ролик и звук приходят
     * одиночной записью, и ключ у неё зависит от модели; часть моделей
     * отдаёт прямо адрес строкой, а часть — список записей под тем же
     * ключом, хотя просили один файл.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<int, mixed>
     */
    private function singleFileOf(array $payload): array
    {
        foreach (['video', 'audio', 'audio_file', 'audio_url', 'speaker_embedding'] as $key) {
            $single = $payload[$key] ?? null;

            if (is_array($single)) {
                return array_is_list($single) ? $single : [$single];
            }

            if (is_string($single) && $single !== '') {
                return [['url' => $single]];
            }
        }

        return [];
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
    private function request(?string $proxy, string $timeout, ?string $key = null): PendingRequest
    {
        $request = $this->http
            ->withHeaders(['Authorization' => 'Key '.($key ?? $this->config->string('fal.key'))])
            ->acceptJson()
            ->timeout($this->config->integer('fal.timeouts.'.$timeout));

        return $proxy === null ? $request : $request->withOptions(['proxy' => $proxy]);
    }

    /**
     * Обязателен ли прокси. Прямые обращения допускает только локальная
     * разработка: в остальных окружениях запрос без прокси уйдёт с адреса
     * приложения, а такие обращения к провайдеру запрещены.
     */
    private function isProxyRequired(): bool
    {
        return ! $this->application->environment('local');
    }

    /**
     * Адрес прокси или `null`, если он не задан: в рабочем окружении без него
     * запрос не уходит вовсе, в локальной разработке идёт напрямую.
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

    /**
     * Адрес начала загрузки в хранилище провайдера. Поколение хранилища
     * провайдер выбирает параметром запроса.
     */
    private function uploadEndpoint(): string
    {
        return rtrim(string: $this->config->string('fal.storage_url'), characters: '/')
            .'/'
            .ltrim(string: $this->config->string('fal.paths.upload'), characters: '/')
            .'?storage_type='.self::UPLOAD_STORAGE_TYPE;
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
     * Причина отказа по ответу провайдера. Отказ проверки содержимого стоит
     * отдельно от прочих: повтор его не исправит, пока пользователь
     * не изменит текст запроса, и сказать ему об этом общей формулировкой
     * нельзя. Ищется он по телу ответа целиком: поле, в котором провайдер
     * называет причину, у разных моделей своё, а сам оборот один.
     */
    private function responseFailureReason(Response $response): MediaFailureReason
    {
        return str_contains(haystack: mb_strtolower($response->body()), needle: self::CONTENT_POLICY_MARKER)
            ? MediaFailureReason::ContentRejected
            : MediaFailureReason::ProviderError;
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

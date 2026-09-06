<?php

declare(strict_types=1);

namespace App\Integrations\Contracts;

use App\Data\Provider\ImageModelCatalogData;
use App\Data\Provider\MediaBillingEventsData;
use App\Data\Provider\MediaGenerationRequestData;
use App\Data\Provider\MediaResultData;
use App\Data\Provider\MediaStatusData;
use App\Data\Provider\MediaSubmissionData;
use Carbon\CarbonImmutable;

/**
 * Единственный выход к провайдеру генерации медиа. За контрактом скрыты формат
 * запроса, разбор ответа, обработка ошибок и приведение единиц провайдера
 * к внутренним. Ошибки транспорта наружу исключением не выходят: каждая
 * операция возвращает результат с причиной, чтобы удержание можно было вернуть.
 */
interface MediaProvider
{
    /**
     * Описания моделей изображений перечня приложения. Наружу отдаются только
     * поддерживаемые описания; коды, которых у провайдера нет, и коды, которые
     * приложение считать не умеет, возвращаются отдельными списками.
     *
     * @param  array<int, string>  $modelCodes  коды эндпоинтов перечня приложения
     */
    public function imageModelDescriptions(array $modelCodes): ImageModelCatalogData;

    /**
     * Поставить генерацию в очередь провайдера.
     */
    public function submitImageGeneration(MediaGenerationRequestData $request): MediaSubmissionData;

    /**
     * Состояние запроса в очереди провайдера.
     */
    public function imageRequestStatus(string $modelCode, string $requestId): MediaStatusData;

    /**
     * Результат выполненного запроса.
     */
    public function imageRequestResult(string $modelCode, string $requestId): MediaResultData;

    /**
     * Содержимое файла результата или `null`, если скачать его не удалось.
     */
    public function downloadImage(string $url): ?string;

    /**
     * Фактический счёт провайдера за период: стоимость каждого запроса,
     * уже приведённая к внутренней единице. Начало периода включительно,
     * конец — исключительно. Пустой список — не отказ: провайдер за этот
     * период счёта не выставлял.
     */
    public function billingEvents(CarbonImmutable $start, CarbonImmutable $end): MediaBillingEventsData;
}

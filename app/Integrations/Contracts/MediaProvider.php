<?php

declare(strict_types=1);

namespace App\Integrations\Contracts;

use App\Data\Provider\AudioModelCatalogData;
use App\Data\Provider\ImageModelCatalogData;
use App\Data\Provider\MediaBillingEventsData;
use App\Data\Provider\MediaDownloadData;
use App\Data\Provider\MediaGenerationRequestData;
use App\Data\Provider\MediaResultData;
use App\Data\Provider\MediaStatusData;
use App\Data\Provider\MediaSubmissionData;
use App\Data\Provider\VideoModelCatalogData;
use Carbon\CarbonImmutable;

/**
 * Единственный выход к провайдеру генерации медиа. За контрактом скрыты формат
 * запроса, разбор ответа, обработка ошибок и приведение единиц провайдера
 * к внутренним. Ошибки транспорта наружу исключением не выходят: каждая
 * операция возвращает результат с причиной, чтобы удержание можно было вернуть.
 *
 * Контракт нейтрален к виду носителя: отдельно запрашиваются только описания
 * моделей — их поля у изображений, видео и аудио различаются, — а очередь,
 * статус, результат, скачивание файла и счёт за период одни на все домены.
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
     * Описания моделей видео перечня приложения. Отбор тот же, что у моделей
     * изображений, но поля описания свои: у видео нет ни числа файлов
     * за генерацию, ни ограничений размера результата.
     *
     * @param  array<int, string>  $modelCodes  коды эндпоинтов перечня приложения
     */
    public function videoModelDescriptions(array $modelCodes): VideoModelCatalogData;

    /**
     * Описания аудио-моделей перечня приложения. Отбор тот же, но поля свои:
     * у аудио нет ни режима работы, ни размера результата, зато есть имена
     * полей текста, голоса и длительности и перечень голосов.
     *
     * @param  array<int, string>  $modelCodes  коды эндпоинтов перечня приложения
     */
    public function audioModelDescriptions(array $modelCodes): AudioModelCatalogData;

    /**
     * Поставить генерацию в очередь провайдера.
     */
    public function submitGeneration(MediaGenerationRequestData $request): MediaSubmissionData;

    /**
     * Состояние запроса в очереди провайдера.
     */
    public function requestStatus(string $modelCode, string $requestId): MediaStatusData;

    /**
     * Результат выполненного запроса.
     */
    public function requestResult(string $modelCode, string $requestId): MediaResultData;

    /**
     * Скачать файл результата во временный файл и вернуть путь к нему либо
     * причину отказа. В память файл не читается: результат бывает в десятки
     * мегабайт. Убрать временный файл обязан вызывающий.
     *
     * @param  int|null  $timeoutSeconds  свой срок скачивания вместо общего:
     *                                    результат из нескольких файлов делит
     *                                    один срок на все, иначе задача,
     *                                    внутри которой идёт скачивание,
     *                                    не пережила бы его
     */
    public function downloadFile(string $url, ?int $timeoutSeconds = null): MediaDownloadData;

    /**
     * Фактический счёт провайдера за период: стоимость каждого запроса,
     * уже приведённая к внутренней единице. Начало периода включительно,
     * конец — исключительно. Пустой список — не отказ: провайдер за этот
     * период счёта не выставлял.
     */
    public function billingEvents(CarbonImmutable $start, CarbonImmutable $end): MediaBillingEventsData;
}

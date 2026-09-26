<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Actions\Billing\SettleHold;
use App\Actions\Telegram\NotifyGenerationFinished;
use App\Data\Billing\BillingUnitsData;
use App\Data\Provider\MediaFileData;
use App\Data\Video\VideoGenerationParameterData;
use App\Data\Video\VideoPriceRuleData;
use App\Enums\MediaFailureReason;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Integrations\Contracts\MediaProvider;
use App\Models\VideoGeneration;
use App\Support\MediaFileExtension;
use App\Support\MediaGenerationLock;
use App\Support\MediaPricing;
use App\Support\VideoPricing;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Завершение генерации: ролик скачивается, сохраняется в собственную коллекцию,
 * и в одной транзакции удержание закрывается, а списывается фактическая
 * стоимость.
 *
 * Длительность результата из файла не читается: она объявлена при запуске
 * и записана в генерации, поэтому источник расчёта до запуска и при списании
 * один и тот же, а расхождение с фактом ловит суточная сверка.
 *
 * Скачанное, роликом не являющееся, результатом не становится: генерация
 * завершается отказом с полным возвратом удержания — как при сорвавшемся
 * скачивании, — а файл не сохраняется. Скачивание смотрит только на код
 * ответа и размер тела, поэтому досюда доходит и страница ошибки хранилища,
 * и оборванная загрузка, а сохранённый под именем mp4 обломок пользователь
 * оплатил бы как результат. Формата при этом не требуется никакого:
 * приложение его пользователю не обещает.
 *
 * Генерация, удержание под которую к этому моменту уже снято по истечении
 * срока, до результата не доводится: она завершается отказом, а списания
 * не происходит. Списать после снятого удержания значило бы взять деньги
 * там, где пользователю уже сказали, что их вернули.
 *
 * Ключ идемпотентности не даёт повторной доставке задачи списать дважды.
 *
 * Всё завершение идёт под именованной блокировкой на эту генерацию: файл
 * результата прикрепляется до транзакции со списанием, поэтому два
 * одновременных завершения успели бы прикрепить две копии ролика прежде, чем
 * блокировка внутри транзакции отсекла бы двойное списание. Не получивший
 * блокировку опрос выходит молча, не обращаясь к провайдеру.
 */
final class CompleteVideoGeneration
{
    use AsAction;

    /** Расширение файла результата, если тип скачанного файла приложению незнаком. */
    private const string FALLBACK_EXTENSION = 'mp4';

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly SettleHold $settleHold,
        private readonly FailVideoGeneration $failVideoGeneration,
        private readonly ConnectionInterface $connection,
        private readonly MediaGenerationLock $generationLock,
        private readonly MediaFileExtension $fileExtension,
        private readonly NotifyGenerationFinished $notifyGenerationFinished,
    ) {}

    public function handle(int $generationId): void
    {
        $lock = $this->generationLock->completion(
            kind: MediaGenerationKind::Video,
            generationId: $generationId,
        );

        if (! $lock->get()) {
            return;
        }

        try {
            $this->complete($generationId);
        } finally {
            $lock->release();
        }
    }

    /**
     * Завершение генерации под уже взятой блокировкой. Оборвавшаяся связь
     * с провайдером генерацию не завершает: шаг остаётся несостоявшимся,
     * запись — в выполнении, и задача опроса возвращается к ней снова.
     */
    private function complete(int $generationId): void
    {
        $generation = VideoGeneration::query()->find($generationId);

        if (! $generation instanceof VideoGeneration) {
            return;
        }

        if ($generation->status->isFinished() || $generation->provider_request_id === null) {
            return;
        }

        if ($generation->hasReleasedHold()) {
            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::HoldExpired,
            );

            return;
        }

        $result = $this->mediaProvider->requestResult(
            modelCode: $generation->videoModel->model_code,
            requestId: $generation->provider_request_id,
        );

        if (! $result->isCompleted) {
            if ($result->failureReason?->isConnectionFailure() === true) {
                return;
            }

            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($result->failureReason),
            );

            return;
        }

        $video = $result->files[0] ?? null;

        if (! $video instanceof MediaFileData) {
            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::ProviderError,
            );

            return;
        }

        $download = $this->mediaProvider->downloadFile($video->url);

        if (! $download->isDownloaded || $download->path === null) {
            if ($download->failureReason?->isConnectionFailure() === true) {
                return;
            }

            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($download->failureReason),
            );

            return;
        }

        $extension = $this->fileExtension->of(
            path: $download->path,
            kind: MediaGenerationKind::Video,
            fallback: self::FALLBACK_EXTENSION,
        );

        if ($extension === null) {
            @unlink($download->path);

            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::DownloadFailed,
            );

            return;
        }

        $this->storeVideo(generation: $generation, path: $download->path, extension: $extension);
        $this->settle($generation);
    }

    /**
     * Ролик результата в собственной коллекции генерации: скачанный временный
     * файл переносится в медиатеку. Имя провайдера не переносится: наружу
     * оно и так не уходит, а путь в хранилище строится по идентификатору
     * записи медиатеки. Расширение приходит прочитанным из содержимого файла,
     * а не из адреса провайдера: под ним ролик скачивает пользователь и под ним
     * же его наследует копия исходного файла в следующей генерации.
     * Не прикрепившийся файл убирается — иначе он остался бы во временном
     * каталоге воркера навсегда.
     */
    private function storeVideo(VideoGeneration $generation, string $path, string $extension): void
    {
        try {
            $generation->addMedia($path)
                ->usingFileName('result.'.$extension)
                ->withCustomProperties([VideoGeneration::DURATION_PROPERTY => $generation->duration_seconds])
                ->toMediaCollection(VideoGeneration::RESULT_COLLECTION);
        } catch (Throwable $exception) {
            @unlink($path);

            throw $exception;
        }
    }

    /**
     * Расчёт с пользователем: удержание закрывается, списывается фактическая
     * стоимость по длительности, формуле модели и цене провайдера за единицу.
     * Наценка берётся сохранённая при запуске: изменённая после запуска, она
     * уже начатую операцию не пересчитывает. Генерация на модели, стоимость
     * которой посчитать нечем, завершается отказом с полным возвратом
     * удержания.
     */
    private function settle(VideoGeneration $generation): void
    {
        $rule = $generation->videoModel->price_rule;
        $unitPrice = $generation->videoModel->unitPrice();

        $units = $rule instanceof VideoPriceRuleData
            ? VideoPricing::units(
                rule: $rule,
                durationSeconds: $generation->duration_seconds,
                parameters: $this->parametersOf($generation),
            )
            : null;

        if (! $units instanceof BillingUnitsData || $unitPrice === null) {
            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::ProviderError,
            );

            return;
        }

        $costThousandths = MediaPricing::costThousandths(units: $units, unitPrice: $unitPrice);
        $providerCost = MediaPricing::providerCost($costThousandths);
        $chargedAmount = MediaPricing::amount(
            costThousandths: $costThousandths,
            markupPercent: $generation->markup_percent,
        );

        $settled = $this->connection->transaction(function () use ($generation, $providerCost, $chargedAmount): bool {
            $locked = VideoGeneration::query()
                ->whereKey($generation->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof VideoGeneration || $locked->status->isFinished()) {
                return false;
            }

            $locked->status = MediaGenerationStatus::Succeeded;
            $locked->provider_cost = $providerCost;
            $locked->charged_amount = $chargedAmount;
            $locked->finished_at = now();
            $locked->save();

            $this->settleHold->handle(
                user: $locked->user,
                hold: $locked->activeHold(),
                chargedAmount: $chargedAmount,
                providerCost: $providerCost,
                idempotencyKey: 'video-generation:'.$locked->id.':settle',
                subject: $locked,
            );

            return true;
        });

        if ($settled) {
            // Сообщение уходит только после фиксации транзакции списания
            // и судьбу генерации не меняет: его неудача не трогает ни статус,
            // ни списание, ни возврат удержания.
            $this->notifyGenerationFinished->handle(
                kind: MediaGenerationKind::Video,
                generationId: $generation->id,
            );
        }
    }

    /**
     * Выбранные значения параметров генерации.
     *
     * @return array<int, VideoGenerationParameterData>
     */
    private function parametersOf(VideoGeneration $generation): array
    {
        $parameters = [];

        foreach ($generation->parameters as $parameter) {
            $parameters[] = $parameter;
        }

        return $parameters;
    }

    /**
     * Причина отказа провайдера в терминах генерации.
     */
    private function failureReason(?MediaFailureReason $reason): MediaGenerationFailureReason
    {
        return match ($reason) {
            MediaFailureReason::ProxyUnavailable => MediaGenerationFailureReason::ProxyUnavailable,
            MediaFailureReason::Timeout => MediaGenerationFailureReason::Timeout,
            MediaFailureReason::ContentRejected => MediaGenerationFailureReason::ContentRejected,
            default => MediaGenerationFailureReason::ProviderError,
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Actions\Billing\SettleHold;
use App\Data\Billing\BillingUnitsData;
use App\Data\Provider\MediaFileData;
use App\Data\Video\VideoGenerationParameterData;
use App\Data\Video\VideoPriceRuleData;
use App\Enums\MediaFailureReason;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use App\Integrations\Contracts\MediaProvider;
use App\Models\VideoGeneration;
use App\Support\MediaPricing;
use App\Support\VideoPricing;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Завершение генерации: ролик скачивается, сохраняется в собственную коллекцию,
 * и в одной транзакции удержание закрывается, а списывается фактическая
 * стоимость.
 *
 * Длительность результата из файла не читается: она объявлена при запуске
 * и записана в генерации, поэтому источник расчёта до запуска и при списании
 * один и тот же, а расхождение с фактом ловит суточная сверка.
 *
 * Если удержание к этому моменту уже закрыто по истечении срока, повторное
 * не создаётся: списывается только фактическая стоимость.
 *
 * Ключ идемпотентности не даёт повторной доставке задачи списать дважды.
 */
final class CompleteVideoGeneration
{
    use AsAction;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly SettleHold $settleHold,
        private readonly FailVideoGeneration $failVideoGeneration,
        private readonly ConnectionInterface $connection,
    ) {}

    public function handle(int $generationId): void
    {
        $generation = VideoGeneration::query()->find($generationId);

        if (! $generation instanceof VideoGeneration) {
            return;
        }

        if ($generation->status->isFinished() || $generation->provider_request_id === null) {
            return;
        }

        $result = $this->mediaProvider->requestResult(
            modelCode: $generation->videoModel->model_code,
            requestId: $generation->provider_request_id,
        );

        if (! $result->isCompleted) {
            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($result->failureReason),
            );

            return;
        }

        $video = $result->files[0] ?? null;
        $contents = $video instanceof MediaFileData ? $this->mediaProvider->downloadFile($video->url) : null;

        if (! $video instanceof MediaFileData || $contents === null) {
            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::DownloadFailed,
            );

            return;
        }

        $this->storeVideo(generation: $generation, video: $video, contents: $contents);
        $this->settle($generation);
    }

    /**
     * Ролик результата в собственной коллекции генерации. Имя провайдера
     * не переносится: наружу оно и так не уходит, а путь в хранилище строится
     * по идентификатору записи медиатеки.
     */
    private function storeVideo(VideoGeneration $generation, MediaFileData $video, string $contents): void
    {
        $path = parse_url(url: $video->url, component: PHP_URL_PATH);
        $extension = is_string($path) ? pathinfo(path: $path, flags: PATHINFO_EXTENSION) : '';

        $generation->addMediaFromString($contents)
            ->usingFileName('result.'.($extension !== '' ? $extension : 'mp4'))
            ->withCustomProperties([VideoGeneration::DURATION_PROPERTY => $generation->duration_seconds])
            ->toMediaCollection(VideoGeneration::RESULT_COLLECTION);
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

        $this->connection->transaction(function () use ($generation, $providerCost, $chargedAmount): void {
            $locked = VideoGeneration::query()
                ->whereKey($generation->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof VideoGeneration || $locked->status->isFinished()) {
                return;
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
        });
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
            default => MediaGenerationFailureReason::ProviderError,
        };
    }
}

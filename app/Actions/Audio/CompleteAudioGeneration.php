<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Actions\Billing\SettleHold;
use App\Data\Audio\AudioPriceRuleData;
use App\Data\Audio\AudioTrackFileData;
use App\Data\Provider\MediaFileData;
use App\Enums\AudioTrack;
use App\Enums\MediaFailureReason;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Integrations\Contracts\MediaProvider;
use App\Models\AudioGeneration;
use App\Support\AudioPricing;
use App\Support\MediaGenerationLock;
use App\Support\MediaPricing;
use Illuminate\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Завершение генерации: файл скачивается, сохраняется в собственную коллекцию,
 * и в одной транзакции удержание закрывается, а списывается фактическая
 * стоимость. У расшифровки файла нет — провайдер отвечает текстом, — и текст
 * сохраняется той же транзакцией, что закрывает удержание.
 *
 * Длительность результата из файла не читается: она объявлена при запуске
 * и записана в генерации, поэтому источник расчёта до запуска и при списании
 * один и тот же, а расхождение с фактом ловит суточная сверка. Число знаков
 * текста известно точно и тоже записано при запуске.
 *
 * Если удержание к этому моменту уже закрыто по истечении срока, повторное
 * не создаётся: списывается только фактическая стоимость.
 *
 * Ключ идемпотентности не даёт повторной доставке задачи списать дважды.
 *
 * Файловое завершение идёт под именованной блокировкой на эту генерацию:
 * файл результата прикрепляется до транзакции со списанием, поэтому два
 * одновременных завершения успели бы прикрепить две копии файла прежде, чем
 * блокировка внутри транзакции отсекла бы двойное списание. Не получивший
 * блокировку опрос выходит молча, не обращаясь к провайдеру.
 *
 * Текстовое завершение этой блокировки не берёт: прикреплять нечего, текст
 * записывается той же транзакцией, что и списание, а от двойного списания
 * его защищают блокировка самой записи и ключ идемпотентности.
 */
final class CompleteAudioGeneration
{
    use AsAction;

    /** Расширение файла результата: приложение везде просит mp3. */
    private const string RESULT_EXTENSION = 'mp3';

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly SettleHold $settleHold,
        private readonly FailAudioGeneration $failAudioGeneration,
        private readonly ConnectionInterface $connection,
        private readonly MediaGenerationLock $generationLock,
        private readonly Config $config,
    ) {}

    public function handle(int $generationId): void
    {
        $generation = AudioGeneration::query()->find($generationId);

        if (! $generation instanceof AudioGeneration) {
            return;
        }

        if ($generation->kind->hasTextResult()) {
            $this->complete($generationId);

            return;
        }

        $lock = $this->generationLock->completion(
            kind: MediaGenerationKind::Audio,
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
        $generation = AudioGeneration::query()->find($generationId);

        if (! $generation instanceof AudioGeneration) {
            return;
        }

        if ($generation->status->isFinished() || $generation->provider_request_id === null) {
            return;
        }

        $result = $this->mediaProvider->requestResult(
            modelCode: $generation->audioModel->model_code,
            requestId: $generation->provider_request_id,
        );

        if (! $result->isCompleted) {
            if ($result->failureReason?->isConnectionFailure() === true) {
                return;
            }

            $this->failAudioGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($result->failureReason),
            );

            return;
        }

        if ($generation->kind->hasTextResult()) {
            if ($result->text === null) {
                $this->failAudioGeneration->handle(
                    generationId: $generation->id,
                    reason: MediaGenerationFailureReason::ProviderError,
                );

                return;
            }

            $this->settle(generation: $generation, transcript: $result->text);

            return;
        }

        if ($generation->audioModel->operation?->hasMultipleResults() === true) {
            $this->completeWithTracks(generation: $generation, files: $result->files);

            return;
        }

        $audio = $result->files[0] ?? null;

        if (! $audio instanceof MediaFileData) {
            $this->failAudioGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::ProviderError,
            );

            return;
        }

        $download = $this->mediaProvider->downloadFile($audio->url);

        if (! $download->isDownloaded || $download->path === null) {
            if ($download->failureReason?->isConnectionFailure() === true) {
                return;
            }

            $this->failAudioGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($download->failureReason),
            );

            return;
        }

        $this->storeAudio(generation: $generation, path: $download->path);
        $this->settle($generation);
    }

    /**
     * Завершение разделения записи на дорожки: файлов несколько, и все они
     * принадлежат одной генерации. Списание при этом одно и считается
     * по длительности исходной записи — провайдер выставляет счёт за один
     * запрос, и число дорожек в цену не входит.
     *
     * Сорвавшееся скачивание любой дорожки оставляет генерацию в выполнении,
     * если связь оборвалась: задача опроса вернётся к ней снова, а уже
     * скачанные временные файлы убираются.
     *
     * Срок скачивания у всех дорожек общий и равен сроку одного файла
     * результата: завершение идёт внутри задачи опроса, и её срок посчитан
     * по одному скачиванию. Возьми каждая дорожка полный срок — шесть дорожек
     * заняли бы шесть сроков, задачу убило бы на середине, а генерация ходила
     * бы по кругу до истечения удержания и вернулась бы пользователю ошибкой
     * с полным возвратом уже оплаченной провайдеру работы.
     *
     * @param  array<int, MediaFileData>  $files
     */
    private function completeWithTracks(AudioGeneration $generation, array $files): void
    {
        if ($files === []) {
            $this->failAudioGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::ProviderError,
            );

            return;
        }

        $tracks = [];
        $timeoutSeconds = $this->trackDownloadTimeout(count($files));

        foreach ($files as $file) {
            $download = $this->mediaProvider->downloadFile(url: $file->url, timeoutSeconds: $timeoutSeconds);

            if (! $download->isDownloaded || $download->path === null) {
                foreach ($tracks as $downloaded) {
                    @unlink($downloaded->path);
                }

                if ($download->failureReason?->isConnectionFailure() === true) {
                    return;
                }

                $this->failAudioGeneration->handle(
                    generationId: $generation->id,
                    reason: $this->failureReason($download->failureReason),
                );

                return;
            }

            $tracks[] = new AudioTrackFileData(
                path: $download->path,
                name: $file->name ?? 'track-'.(count($tracks) + 1),
            );
        }

        $this->storeTracks(generation: $generation, tracks: $tracks);
        $this->settle($generation);
    }

    /**
     * Срок скачивания одной дорожки: общий срок скачивания результата,
     * поделённый на число дорожек. Меньше секунды не отдаётся — запрос
     * с нулевым сроком не отправить.
     */
    private function trackDownloadTimeout(int $files): int
    {
        return max(1, intdiv(num1: $this->config->integer('fal.timeouts.download'), num2: $files));
    }

    /**
     * Дорожки в собственной коллекции генерации: у каждой своё имя, и оно
     * показывается пользователю рядом с плеером. Не прикрепившийся файл
     * убирается — иначе он остался бы во временном каталоге воркера навсегда.
     *
     * @param  array<int, AudioTrackFileData>  $tracks
     */
    private function storeTracks(AudioGeneration $generation, array $tracks): void
    {
        foreach ($tracks as $track) {
            try {
                $generation->addMedia($track->path)
                    ->usingFileName($track->name.'.'.self::RESULT_EXTENSION)
                    ->usingName(AudioTrack::titleOf($track->name))
                    ->toMediaCollection(AudioGeneration::TRACKS_COLLECTION);
            } catch (Throwable $exception) {
                @unlink($track->path);

                throw $exception;
            }
        }
    }

    /**
     * Файл результата в собственной коллекции генерации: скачанный временный
     * файл переносится в медиатеку. Имя провайдера не переносится: наружу
     * оно и так не уходит, а путь в хранилище строится по идентификатору
     * записи медиатеки. Не прикрепившийся файл убирается — иначе он остался бы
     * во временном каталоге воркера навсегда.
     */
    private function storeAudio(AudioGeneration $generation, string $path): void
    {
        try {
            $generation->addMedia($path)
                ->usingFileName('result.'.self::RESULT_EXTENSION)
                ->toMediaCollection(AudioGeneration::RESULT_COLLECTION);
        } catch (Throwable $exception) {
            @unlink($path);

            throw $exception;
        }
    }

    /**
     * Расчёт с пользователем: удержание закрывается, списывается фактическая
     * стоимость по длине текста, длительности, формуле модели и цене
     * провайдера за единицу; у двухступенчатой модели ступени складываются
     * так же, как при объявлении цены. Наценка берётся сохранённая при запуске:
     * изменённая после запуска, она уже начатую операцию не пересчитывает.
     * Генерация на модели, стоимость которой посчитать нечем, завершается
     * отказом с полным возвратом удержания.
     *
     * @param  string|null  $transcript  текст расшифровки, если результат пришёл им
     */
    private function settle(AudioGeneration $generation, ?string $transcript = null): void
    {
        $rule = $generation->audioModel->price_rule;
        $unitPrice = $generation->audioModel->unitPrice();

        $costThousandths = $rule instanceof AudioPriceRuleData && $unitPrice !== null
            ? AudioPricing::costThousandths(
                rule: $rule,
                unitPrice: $unitPrice,
                preparationRule: $generation->audioModel->preparation_price_rule,
                preparationUnitPrice: $generation->audioModel->preparationUnitPrice(),
                promptCharacters: $generation->prompt_characters,
                durationSeconds: $generation->duration_seconds,
            )
            : null;

        if ($costThousandths === null) {
            $this->failAudioGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::ProviderError,
            );

            return;
        }

        $providerCost = MediaPricing::providerCost($costThousandths);
        $chargedAmount = MediaPricing::amount(
            costThousandths: $costThousandths,
            markupPercent: $generation->markup_percent,
        );

        $this->connection->transaction(function () use ($generation, $providerCost, $chargedAmount, $transcript): void {
            $locked = AudioGeneration::query()
                ->whereKey($generation->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof AudioGeneration || $locked->status->isFinished()) {
                return;
            }

            $locked->status = MediaGenerationStatus::Succeeded;
            $locked->transcript = $transcript;
            $locked->provider_cost = $providerCost;
            $locked->charged_amount = $chargedAmount;
            $locked->finished_at = now();
            $locked->save();

            $this->settleHold->handle(
                user: $locked->user,
                hold: $locked->activeHold(),
                chargedAmount: $chargedAmount,
                providerCost: $providerCost,
                idempotencyKey: 'audio-generation:'.$locked->id.':settle',
                subject: $locked,
            );
        });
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

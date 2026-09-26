<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Actions\Billing\SettleHold;
use App\Actions\Telegram\NotifyGenerationFinished;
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
use App\Support\MediaMp3Converter;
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
 * Генерация, удержание под которую к этому моменту уже снято по истечении
 * срока, до результата не доводится: она завершается отказом, а списания
 * не происходит. Списать после снятого удержания значило бы взять деньги
 * там, где пользователю уже сказали, что их вернули.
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
        private readonly MediaMp3Converter $mp3Converter,
        private readonly Config $config,
        private readonly NotifyGenerationFinished $notifyGenerationFinished,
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

        if ($generation->hasReleasedHold()) {
            $this->failAudioGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::HoldExpired,
            );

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

        $audioPath = $this->mp3Converter->mp3Of($download->path);

        if ($audioPath === null) {
            @unlink($download->path);

            $this->failAudioGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::DownloadFailed,
            );

            return;
        }

        $this->storeAudio(generation: $generation, path: $audioPath);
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
     * Каждая дорожка проходит то же приведение к mp3, что и одиночный
     * результат: под расширением mp3 она уходит в медиатеку и в скачивание,
     * а формат ответа провайдер выбирает сам.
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
                $this->discardTracks($tracks);

                if ($download->failureReason?->isConnectionFailure() === true) {
                    return;
                }

                $this->failAudioGeneration->handle(
                    generationId: $generation->id,
                    reason: $this->failureReason($download->failureReason),
                );

                return;
            }

            $trackPath = $this->mp3Converter->mp3Of($download->path);

            if ($trackPath === null) {
                @unlink($download->path);
                $this->discardTracks($tracks);

                $this->failAudioGeneration->handle(
                    generationId: $generation->id,
                    reason: MediaGenerationFailureReason::DownloadFailed,
                );

                return;
            }

            $tracks[] = new AudioTrackFileData(
                path: $trackPath,
                name: $file->name ?? 'track-'.(count($tracks) + 1),
            );
        }

        $this->storeTracks(generation: $generation, tracks: $tracks);
        $this->settle($generation);
    }

    /**
     * Убрать временные файлы дорожек, которые в медиатеку не попали: иначе
     * они остались бы во временном каталоге воркера навсегда.
     *
     * @param  array<int, AudioTrackFileData>  $tracks
     */
    private function discardTracks(array $tracks): void
    {
        foreach ($tracks as $track) {
            @unlink($track->path);
        }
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
     * показывается пользователю рядом с плеером. Имя файла при этом строит
     * само приложение: ключ ответа провайдера уходит только в показываемое
     * название, а в имени файла он нёс бы и собственное расширение.
     *
     * Не прикрепившиеся файлы убираются — и та дорожка, на которой сорвалось
     * прикрепление, и все следующие за ней: иначе они остались бы во временном
     * каталоге воркера навсегда.
     *
     * @param  array<int, AudioTrackFileData>  $tracks
     */
    private function storeTracks(AudioGeneration $generation, array $tracks): void
    {
        foreach ($tracks as $index => $track) {
            try {
                $generation->addMedia($track->path)
                    ->usingFileName(AudioTrack::fileNameOf(name: $track->name, position: $index + 1).'.'.self::RESULT_EXTENSION)
                    ->usingName(AudioTrack::titleOf($track->name))
                    ->toMediaCollection(AudioGeneration::TRACKS_COLLECTION);
            } catch (Throwable $exception) {
                $this->discardTracks(array_slice(array: $tracks, offset: $index));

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
     * так же, как при объявлении цены. Число единиц даёт то же правило, что
     * объявляло цену до запуска, — и заказанную парой чисел работу оно берёт
     * из самой записи генерации. Наценка берётся сохранённая при запуске:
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
                durationSeconds: AudioPricing::billedSeconds(
                    audioModel: $generation->audioModel,
                    durationSeconds: $generation->duration_seconds,
                    rangeStartSeconds: $generation->range_start_seconds,
                    rangeEndSeconds: $generation->range_end_seconds,
                ),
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

        $settled = $this->connection->transaction(function () use ($generation, $providerCost, $chargedAmount, $transcript): bool {
            $locked = AudioGeneration::query()
                ->whereKey($generation->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof AudioGeneration || $locked->status->isFinished()) {
                return false;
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

            return true;
        });

        if ($settled) {
            // Сообщение уходит только после фиксации транзакции списания
            // и судьбу генерации не меняет: его неудача не трогает ни статус,
            // ни списание, ни возврат удержания.
            $this->notifyGenerationFinished->handle(
                kind: MediaGenerationKind::Audio,
                generationId: $generation->id,
            );
        }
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

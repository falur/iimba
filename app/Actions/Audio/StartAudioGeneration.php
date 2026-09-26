<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Actions\Billing\HoldFunds;
use App\Data\Audio\AudioGenerationRequestData;
use App\Data\Audio\AudioGenerationStartResultData;
use App\Enums\MediaGenerationStatus;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Models\BalanceOperation;
use App\Models\User;
use App\Support\ApplicationSettings;
use App\Support\AudioPricing;
use Illuminate\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Запуск генерации аудио. Последовательно проверяются предусловия: модель
 * доступна для новых запросов, вид с загруженной записью её получил и её
 * длительность прочитана, голос модели выбран и доступен, текст укладывается
 * в объявленный схемой предел, длительность лежит в границах модели, число
 * незавершённых генераций всех медиа-доменов меньше общего предела,
 * доступного баланса хватает на объявленную цену. Отказ возвращается
 * с причиной и её мерой и не оставляет ни записи генерации, ни операции
 * в журнале.
 *
 * Исходным файлом служит либо загруженный, либо результат собственной
 * готовой генерации: записи берутся из истории аудио, ролики — из истории
 * видео. Нечитаемый файл останавливает запуск раньше всего денежного: число
 * единиц у таких видов даёт сам файл, и объявить цену такой генерации нечем
 * — и у моделей с ценой за генерацию тоже, хотя на цену длительность там
 * не влияет: единый отказ понятнее правила с исключением, а файл, который
 * приложение не разобрало, провайдер почти наверняка отклонит. Файл длиннее
 * того, что модель берёт за один запуск, к запуску тоже не принимается,
 * и причина отказа тут своя: границы заказанной длительности проверяются
 * только там, где длительность выбирает пользователь. У модели, берущей
 * длительность из файла, те же границы означают предел самого файла,
 * и отказ по ним называл бы недоступной вполне доступную модель.
 *
 * Удерживается та же сумма, что объявлена формой: число единиц даёт
 * `AudioPricing::billedSeconds()` — прочитанная или заказанная длительность
 * у большинства моделей и заказанная парой чисел работа у тех, кому провайдер
 * выставляет счёт за неё.
 *
 * При успехе в одной транзакции создаётся запись в статусе очереди,
 * удерживается объявленная цена и удержание связывается с генерацией.
 * Исходный файл сохраняется следом — файл в объектном хранилище не должен
 * зависеть от исхода транзакции, — и генерация уходит в очередь
 * на выполнение. Выбранный из истории файл копируется в новую генерацию,
 * поэтому удаление исходной записи её не ломает.
 */
final class StartAudioGeneration
{
    use AsAction;

    public function __construct(
        private readonly HoldFunds $holdFunds,
        private readonly EstimateAudioGenerationPrice $estimatePrice,
        private readonly ResolveAudioDuration $resolveDuration,
        private readonly FindAudioSourceMedia $findSourceMedia,
        private readonly RunAudioGeneration $runAudioGeneration,
        private readonly ApplicationSettings $settings,
        private readonly ConnectionInterface $connection,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(User $user, AudioGenerationRequestData $request): AudioGenerationStartResultData
    {
        $audioModel = AudioModel::query()->find($request->audioModelId);

        if (! $audioModel instanceof AudioModel || ! $audioModel->isAvailableForNewRequests()) {
            return AudioGenerationStartResultData::modelUnavailable();
        }

        $sourceMedia = $request->sourceFile === null
            ? $this->findSourceMedia->handle(
                user: $user,
                audioModel: $audioModel,
                sourceGenerationId: $request->sourceGenerationId,
            )
            : null;

        if ($audioModel->requiresSourceFile() && $request->sourceFile === null && ! $sourceMedia instanceof Media) {
            return AudioGenerationStartResultData::sourceFileMissing();
        }

        $promptCharacters = $audioModel->acceptsPrompt() ? mb_strlen($request->prompt) : 0;

        if ($audioModel->requiresPrompt() && $promptCharacters === 0) {
            return AudioGenerationStartResultData::modelUnavailable();
        }

        if (! $audioModel->acceptsPromptLength($promptCharacters)) {
            return AudioGenerationStartResultData::promptTooLong();
        }

        $voice = $this->voiceOf(audioModel: $audioModel, request: $request);

        if ($audioModel->acceptsVoice() && ! $voice instanceof AudioVoice) {
            return AudioGenerationStartResultData::voiceUnavailable();
        }

        $durationSeconds = $this->resolveDuration->handle(
            audioModel: $audioModel,
            durationSeconds: $request->durationSeconds,
            sourceFile: $request->sourceFile,
            sourceMedia: $sourceMedia,
        );

        if ($durationSeconds === null && $audioModel->readsDurationFromSourceFile()) {
            return AudioGenerationStartResultData::sourceAudioUnreadable();
        }

        if ($durationSeconds === null && $audioModel->requiresDuration()) {
            return AudioGenerationStartResultData::modelUnavailable();
        }

        if ($audioModel->offersDurationChoice() && $durationSeconds !== null && ! $audioModel->acceptsDuration($durationSeconds)) {
            return AudioGenerationStartResultData::modelUnavailable();
        }

        if ($durationSeconds !== null && ! $audioModel->acceptsSourceDuration($durationSeconds)) {
            return AudioGenerationStartResultData::sourceFileTooLong();
        }

        $pendingCount = $user->pendingGenerationsCount();

        if ($pendingCount >= User::MAX_PENDING_GENERATIONS) {
            $this->logger->warning(message: 'Генерация не запущена: исчерпан предел одновременных генераций.', context: [
                'user_id' => $user->id,
                'pending_count' => $pendingCount,
            ]);

            return AudioGenerationStartResultData::concurrencyLimit($pendingCount);
        }

        $amount = $this->estimatePrice->handle(
            audioModel: $audioModel,
            promptCharacters: $promptCharacters,
            durationSeconds: AudioPricing::billedSeconds(
                audioModel: $audioModel,
                durationSeconds: $durationSeconds,
                rangeStartSeconds: $request->rangeStartSeconds,
                rangeEndSeconds: $request->rangeEndSeconds,
            ),
        );

        if ($amount === null) {
            return AudioGenerationStartResultData::modelUnavailable();
        }

        $result = $this->startWithHold(
            user: $user,
            audioModel: $audioModel,
            request: $request,
            voice: $voice,
            promptCharacters: $promptCharacters,
            durationSeconds: $durationSeconds,
            amount: $amount,
            sourceMedia: $sourceMedia,
        );

        if ($result->isStarted && $result->generationId !== null) {
            $generation = AudioGeneration::query()->findOrFail($result->generationId);

            $this->storeSourceFile(
                generation: $generation,
                audioModel: $audioModel,
                request: $request,
                sourceMedia: $sourceMedia,
            );

            $this->runAudioGeneration->dispatchJob($generation);
        }

        return $result;
    }

    /**
     * Выбранный голос, если он принадлежит этой модели и доступен для новых
     * запросов. Модели без голоса выбор игнорируют.
     */
    private function voiceOf(AudioModel $audioModel, AudioGenerationRequestData $request): ?AudioVoice
    {
        if (! $audioModel->acceptsVoice() || $request->audioVoiceId === null) {
            return null;
        }

        $voice = $audioModel->voices()->whereKey($request->audioVoiceId)->first();

        return $voice instanceof AudioVoice && $voice->isAvailableForNewRequests() ? $voice : null;
    }

    /**
     * Исходный файл сохраняется в собственную коллекцию генерации и хранится
     * вместе с ней: без него не разобрать спор по списанию, а пользователю
     * он виден плеером в карточке. Выбранный из истории файл копируется,
     * поэтому удаление исходной записи новую генерацию не ломает.
     *
     * Модель, которая исходного файла не принимает, его и не получает:
     * присланный ей файл в запрос к провайдеру не попадает, и хранить
     * его рядом с генерацией незачем.
     */
    private function storeSourceFile(
        AudioGeneration $generation,
        AudioModel $audioModel,
        AudioGenerationRequestData $request,
        ?Media $sourceMedia,
    ): void {
        if (! $audioModel->requiresSourceFile()) {
            return;
        }

        if ($request->sourceFile !== null) {
            $generation->addMedia($request->sourceFile)
                ->usingFileName('source.'.($request->sourceFile->guessExtension() ?? 'bin'))
                ->toMediaCollection(AudioGeneration::SOURCE_COLLECTION);

            return;
        }

        if ($sourceMedia instanceof Media) {
            $sourceMedia->copy(
                model: $generation,
                collectionName: AudioGeneration::SOURCE_COLLECTION,
                fileName: self::sourceFileName($sourceMedia),
            );
        }
    }

    /**
     * Имя, под которым исходный файл ложится в коллекцию новой генерации.
     * Загруженный с устройства называется `source`, и взятый из истории
     * называется так же: прежнее имя `result` говорило бы о файле
     * не то, чем он стал, — исходным файлом этой генерации.
     */
    private static function sourceFileName(Media $media): string
    {
        $extension = pathinfo(path: $media->file_name, flags: PATHINFO_EXTENSION);

        return 'source.'.($extension === '' ? 'bin' : $extension);
    }

    /**
     * Запись генерации и удержание под неё создаются одной транзакцией:
     * генерации без удержания и удержания без генерации быть не может.
     * Наценка запоминается в самой генерации: списание и последующая сверка
     * считаются по ней, а не по наценке, действующей на момент расчёта.
     */
    private function startWithHold(
        User $user,
        AudioModel $audioModel,
        AudioGenerationRequestData $request,
        ?AudioVoice $voice,
        int $promptCharacters,
        ?int $durationSeconds,
        int $amount,
        ?Media $sourceMedia,
    ): AudioGenerationStartResultData {
        return $this->connection->transaction(function () use (
            $user,
            $audioModel,
            $request,
            $voice,
            $promptCharacters,
            $durationSeconds,
            $amount,
            $sourceMedia,
        ): AudioGenerationStartResultData {
            $holdResult = $this->holdFunds->handle(
                user: $user,
                amount: $amount,
                idempotencyKey: 'audio-generation:hold:'.Str::uuid()->toString(),
                expiresAt: now()->addMinutes($this->config->integer('billing.media_hold_lifetime_minutes')),
            );

            if (! $holdResult->isHeld) {
                return AudioGenerationStartResultData::insufficientFunds($holdResult->shortfallAmount);
            }

            $generation = new AudioGeneration;
            $generation->user_id = $user->id;
            $generation->audio_model_id = $audioModel->id;
            $generation->audio_voice_id = $voice?->id;
            $generation->source_generation_id = $sourceMedia instanceof Media ? $request->sourceGenerationId : null;
            $generation->kind = $audioModel->kind;
            $generation->status = MediaGenerationStatus::Queued;
            $generation->prompt = $request->prompt;
            $generation->lyrics = $audioModel->acceptsLyrics() ? $request->lyrics : null;
            $generation->duration_seconds = $durationSeconds;
            $generation->range_start_seconds = $audioModel->rangeForm() === null ? null : $request->rangeStartSeconds;
            $generation->range_end_seconds = $audioModel->rangeForm() === null ? null : $request->rangeEndSeconds;
            $generation->prompt_characters = $promptCharacters;
            $generation->held_amount = $amount;
            $generation->markup_percent = $audioModel->markupPercent($this->settings->defaultMarkupPercent());
            $generation->save();

            $hold = BalanceOperation::query()->find($holdResult->operationId);

            if ($hold instanceof BalanceOperation) {
                $hold->subject()->associate($generation);
                $hold->save();
            }

            return AudioGenerationStartResultData::started(generationId: $generation->id, heldAmount: $amount);
        });
    }
}

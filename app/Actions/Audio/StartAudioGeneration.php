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
use Illuminate\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Запуск генерации аудио. Последовательно проверяются предусловия: модель
 * доступна для новых запросов, голос модели выбран и доступен, текст
 * укладывается в объявленный схемой предел, длительность лежит в границах
 * модели, число незавершённых генераций всех медиа-доменов меньше общего
 * предела, доступного баланса хватает на объявленную цену. Отказ возвращается
 * с причиной и её мерой и не оставляет ни записи генерации, ни операции
 * в журнале.
 *
 * При успехе в одной транзакции создаётся запись в статусе очереди,
 * удерживается объявленная цена и удержание связывается с генерацией,
 * после чего генерация уходит в очередь на выполнение.
 */
final class StartAudioGeneration
{
    use AsAction;

    public function __construct(
        private readonly HoldFunds $holdFunds,
        private readonly EstimateAudioGenerationPrice $estimatePrice,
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

        $promptCharacters = mb_strlen($request->prompt);

        if ($promptCharacters === 0) {
            return AudioGenerationStartResultData::modelUnavailable();
        }

        if (! $audioModel->acceptsPromptLength($promptCharacters)) {
            return AudioGenerationStartResultData::promptTooLong();
        }

        $voice = $this->voiceOf(audioModel: $audioModel, request: $request);

        if ($audioModel->acceptsVoice() && ! $voice instanceof AudioVoice) {
            return AudioGenerationStartResultData::voiceUnavailable();
        }

        $durationSeconds = $this->durationOf(audioModel: $audioModel, request: $request);

        if ($audioModel->requiresDuration() && $durationSeconds === null) {
            return AudioGenerationStartResultData::modelUnavailable();
        }

        if ($durationSeconds !== null && ! $audioModel->acceptsDuration($durationSeconds)) {
            return AudioGenerationStartResultData::modelUnavailable();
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
            durationSeconds: $durationSeconds,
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
        );

        if ($result->isStarted && $result->generationId !== null) {
            $generation = AudioGeneration::query()->findOrFail($result->generationId);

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
     * Заказанная длительность. Модель, длительности не предлагающая, её
     * не записывает: результат выходит той длины, какой выйдет.
     */
    private function durationOf(AudioModel $audioModel, AudioGenerationRequestData $request): ?int
    {
        return $audioModel->offersDuration() ? $request->durationSeconds : null;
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
    ): AudioGenerationStartResultData {
        return $this->connection->transaction(function () use (
            $user,
            $audioModel,
            $request,
            $voice,
            $promptCharacters,
            $durationSeconds,
            $amount,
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
            $generation->kind = $audioModel->kind;
            $generation->status = MediaGenerationStatus::Queued;
            $generation->prompt = $request->prompt;
            $generation->lyrics = $audioModel->acceptsLyrics() ? $request->lyrics : null;
            $generation->duration_seconds = $durationSeconds;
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

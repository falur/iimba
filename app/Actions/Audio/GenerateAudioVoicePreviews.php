<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Data\Audio\AudioVoicePreviewResultData;
use App\Data\Provider\MediaFileData;
use App\Data\Provider\MediaGenerationRequestData;
use App\Data\Provider\MediaParameterData;
use App\Enums\AudioVoicePreviewState;
use App\Enums\MediaParameterForm;
use App\Integrations\Contracts\MediaProvider;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Support\AudioPriceRules;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Sleep;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Съёмка образцов звучания голосов. Образцов провайдер не отдаёт, поэтому
 * приложение снимает их само: озвучивает одну и ту же фразу каждым голосом
 * и прикрепляет файл к записи голоса.
 *
 * Голос, идентификатор которого провайдер не принял, помечается
 * неподдерживаемым и пользователю больше не предлагается: так перечень,
 * заданный руками, проверяет сам провайдер. Недоступность провайдера голос
 * не портит — он остаётся ждать следующего запуска.
 *
 * Команда разовая и выполняется руками при выкате: обход идёт последовательно,
 * а образец снимается одной генерацией за голос.
 */
final class GenerateAudioVoicePreviews
{
    use AsAction;

    /** Фраза образца: одна и та же у всех голосов, чтобы их было с чем сравнить. */
    public const string PREVIEW_PHRASE = 'Здравствуйте! Так звучит мой голос.';

    /** Сколько ждать между опросами статуса образца. Секунды. */
    private const int POLL_INTERVAL_SECONDS = 3;

    /** Сколько опросов делать, прежде чем считать образец несостоявшимся. */
    private const int POLL_ATTEMPTS = 60;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly AudioPriceRules $priceRules,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param  string|null  $modelCode  ограничить одной моделью каталога
     * @param  bool  $force  переснять и готовые образцы
     */
    public function handle(?string $modelCode = null, bool $force = false): AudioVoicePreviewResultData
    {
        $ready = 0;
        $unsupported = 0;
        $skipped = 0;

        foreach ($this->voices(modelCode: $modelCode, force: $force)->cursor() as $voice) {
            $state = $this->capture($voice);

            match ($state) {
                AudioVoicePreviewState::Ready => $ready++,
                AudioVoicePreviewState::Unsupported => $unsupported++,
                AudioVoicePreviewState::Pending => $skipped++,
            };
        }

        return new AudioVoicePreviewResultData(ready: $ready, unsupported: $unsupported, skipped: $skipped);
    }

    /**
     * Голоса, которым нужен образец. По умолчанию это голоса без готового
     * образца; `--force` берёт и готовые, а `--model=` ограничивает обход
     * одной моделью каталога.
     *
     * @return Builder<AudioVoice>
     */
    private function voices(?string $modelCode, bool $force): Builder
    {
        $voices = AudioVoice::query()
            ->with('audioModel')
            ->whereHas(relation: 'audioModel', callback: static function (Builder $models) use ($modelCode): void {
                if ($modelCode !== null) {
                    $models->where(column: 'model_code', operator: '=', value: $modelCode);
                }
            })
            ->where(column: 'is_listed', operator: '=', value: true)
            ->orderBy('audio_model_id')
            ->orderBy('sort_order')
            ->orderBy('id');

        if (! $force) {
            $voices->where(column: 'preview_state', operator: '!=', value: AudioVoicePreviewState::Ready);
        }

        return $voices;
    }

    /**
     * Снять образец одного голоса. Возвращает состояние, в котором голос
     * остался: готов, не поддерживается либо ждёт следующего запуска.
     */
    private function capture(AudioVoice $voice): AudioVoicePreviewState
    {
        $audioModel = $voice->audioModel;

        if (! $audioModel->acceptsVoice()) {
            return AudioVoicePreviewState::Pending;
        }

        $submission = $this->mediaProvider->submitGeneration($this->previewRequest(
            audioModel: $audioModel,
            voice: $voice,
        ));

        if (! $submission->isSubmitted || $submission->requestId === null) {
            if ($submission->failureReason?->isConnectionFailure() === true) {
                return AudioVoicePreviewState::Pending;
            }

            return $this->markUnsupported($voice);
        }

        $requestId = $submission->requestId;

        if (! $this->awaitCompletion(modelCode: $audioModel->model_code, requestId: $requestId)) {
            return AudioVoicePreviewState::Pending;
        }

        $result = $this->mediaProvider->requestResult(modelCode: $audioModel->model_code, requestId: $requestId);
        $audio = $result->files[0] ?? null;

        if (! $result->isCompleted || ! $audio instanceof MediaFileData) {
            return $result->failureReason?->isConnectionFailure() === true
                ? AudioVoicePreviewState::Pending
                : $this->markUnsupported($voice);
        }

        $download = $this->mediaProvider->downloadFile($audio->url);

        if (! $download->isDownloaded || $download->path === null) {
            return AudioVoicePreviewState::Pending;
        }

        $this->storePreview(voice: $voice, path: $download->path);

        return AudioVoicePreviewState::Ready;
    }

    /**
     * Запрос образца: фраза уходит полем основного текста, голос — своим
     * полем каталога, а сверх них — значения, без которых запрос
     * не выполнится или выполнится дороже объявленного.
     */
    private function previewRequest(AudioModel $audioModel, AudioVoice $voice): MediaGenerationRequestData
    {
        $parameters = [new MediaParameterData(
            name: (string) $audioModel->voice_field,
            value: $voice->voice_id,
            form: MediaParameterForm::Text,
        )];

        foreach ($this->priceRules->fixedFieldsOf($audioModel->model_code) as $field => $value) {
            $parameters[] = new MediaParameterData(name: $field, value: $value, form: MediaParameterForm::Auto);
        }

        return new MediaGenerationRequestData(
            modelCode: $audioModel->model_code,
            prompt: self::PREVIEW_PHRASE,
            parameters: $parameters,
            promptField: $audioModel->prompt_field ?? MediaGenerationRequestData::DEFAULT_PROMPT_FIELD,
        );
    }

    /**
     * Дождаться готовности запроса. `false` — провайдер не довёл его
     * до конца за отведённое число опросов либо связь оборвалась: голос
     * остаётся ждать следующего запуска.
     */
    private function awaitCompletion(string $modelCode, string $requestId): bool
    {
        for ($attempt = 0; $attempt < self::POLL_ATTEMPTS; $attempt++) {
            $status = $this->mediaProvider->requestStatus(modelCode: $modelCode, requestId: $requestId);

            if (! $status->isKnown) {
                return false;
            }

            if ($status->status?->isCompleted() === true) {
                return true;
            }

            Sleep::sleep(self::POLL_INTERVAL_SECONDS);
        }

        return false;
    }

    /**
     * Прикрепить образец к записи голоса. Не прикрепившийся файл убирается —
     * иначе он остался бы во временном каталоге навсегда.
     */
    private function storePreview(AudioVoice $voice, string $path): void
    {
        try {
            $voice->addMedia($path)
                ->usingFileName('preview.mp3')
                ->toMediaCollection(AudioVoice::PREVIEW_COLLECTION);
        } catch (Throwable $exception) {
            @unlink($path);

            throw $exception;
        }

        $voice->preview_state = AudioVoicePreviewState::Ready;
        $voice->save();
    }

    /**
     * Голос, который провайдер не принял: пользователю он не предлагается,
     * а эксплуатации о нём нужно знать — перечень задан руками и мог
     * разойтись с провайдером.
     */
    private function markUnsupported(AudioVoice $voice): AudioVoicePreviewState
    {
        $voice->preview_state = AudioVoicePreviewState::Unsupported;
        $voice->save();

        $this->logger->error(message: 'Провайдер не принял голос при съёмке образца.', context: [
            'audio_model_id' => $voice->audio_model_id,
            'voice_id' => $voice->voice_id,
        ]);

        return AudioVoicePreviewState::Unsupported;
    }

    public function getCommandSignature(): string
    {
        return 'audio-voices:preview {--model= : Ограничить одной моделью каталога} {--force : Переснять готовые образцы}';
    }

    public function getCommandDescription(): string
    {
        return 'Снять образцы звучания голосов озвучки';
    }

    public function asCommand(Command $command): int
    {
        $modelCode = $command->option('model');
        $result = $this->handle(
            modelCode: is_string($modelCode) && $modelCode !== '' ? $modelCode : null,
            force: (bool) $command->option('force'),
        );

        $command->info(sprintf(
            'Образцы сняты: готово %d, не поддерживается %d, отложено %d.',
            $result->ready,
            $result->unsupported,
            $result->skipped,
        ));

        return Command::SUCCESS;
    }
}

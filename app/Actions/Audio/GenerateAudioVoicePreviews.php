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
use App\Support\MediaMp3Converter;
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
 *
 * Каждый образец — платный запрос к провайдеру, поэтому за один запуск
 * снимается не больше предела партии: запуск без единого довода не должен
 * обходить весь справочник. По той же причине предел меньше одного оставляет
 * обход без работы: просивший ноль голосов не должен получить платный запрос.
 * Сколько голосов осталось, команда говорит сама — повторный запуск продолжает
 * с того же места, а осознанно большая партия задаётся явным пределом.
 *
 * Предел по умолчанию берётся только тогда, когда довода нет вовсе. Довод,
 * целым числом не являющийся, — пустая строка из незаполненной переменной
 * скрипта, слово, дробь — команду останавливает: подставленный вместо него
 * предел по умолчанию снял бы двадцать платных образцов там, где их
 * не просили, и молча, потому что с виду запуск отработал бы штатно.
 *
 * Пустой довод модели команду останавливает по той же причине: незаполненная
 * переменная скрипта дала бы `--model=`, и довод превратился бы в своё
 * отсутствие — то есть в весь каталог. Вместе с `--force` это пересъёмка
 * готовых образцов всего каталога вместо одной названной модели.
 *
 * Скачанный образец приводится к mp3 тем же перекодировщиком, что и результат
 * генерации: под расширением mp3 он уходит в медиатеку, а формат ответа
 * провайдер выбирает сам.
 */
final class GenerateAudioVoicePreviews
{
    use AsAction;

    /** Фраза образца: одна и та же у всех голосов, чтобы их было с чем сравнить. */
    public const string PREVIEW_PHRASE = 'Здравствуйте! Так звучит мой голос.';

    /** Имя файла образца в медиатеке: приложение везде просит и хранит mp3. */
    public const string PREVIEW_FILE_NAME = 'preview.mp3';

    /** Сколько голосов снимается за один запуск, если предел не задан явно. */
    public const int DEFAULT_BATCH_LIMIT = 20;

    /** Сколько ждать между опросами статуса образца. Секунды. */
    private const int POLL_INTERVAL_SECONDS = 3;

    /** Сколько опросов делать, прежде чем считать образец несостоявшимся. */
    private const int POLL_ATTEMPTS = 60;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly AudioPriceRules $priceRules,
        private readonly MediaMp3Converter $mp3Converter,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param  string|null  $modelCode  ограничить одной моделью каталога
     * @param  bool  $force  переснять и готовые образцы
     * @param  int  $limit  сколько голосов снять за этот запуск; предел меньше
     *                      одного оставляет обход без работы
     */
    public function handle(
        ?string $modelCode = null,
        bool $force = false,
        int $limit = self::DEFAULT_BATCH_LIMIT,
    ): AudioVoicePreviewResultData {
        $voices = $this->voices(modelCode: $modelCode, force: $force);
        $awaiting = $voices->clone()->count();

        if ($limit < 1) {
            return new AudioVoicePreviewResultData(
                ready: 0,
                unsupported: 0,
                skipped: 0,
                remaining: $awaiting,
            );
        }

        $ready = 0;
        $unsupported = 0;
        $skipped = 0;

        foreach ($voices->limit($limit)->cursor() as $voice) {
            $state = $this->capture($voice);

            match ($state) {
                AudioVoicePreviewState::Ready => $ready++,
                AudioVoicePreviewState::Unsupported => $unsupported++,
                AudioVoicePreviewState::Pending => $skipped++,
            };
        }

        return new AudioVoicePreviewResultData(
            ready: $ready,
            unsupported: $unsupported,
            skipped: $skipped,
            remaining: max(0, $awaiting - $ready - $unsupported),
        );
    }

    /**
     * Голоса, которым нужен образец. По умолчанию это голоса без готового
     * образца; `--force` берёт и готовые, а `--model=` ограничивает обход
     * одной моделью каталога.
     *
     * Голоса моделей, которые голосом из справочника не говорят, в обход
     * не входят вовсе: образец им снять нечем — поля голоса у такой модели
     * нет, — а попав в обход, они вечно числились бы отложенными и обещали
     * эксплуатации работу, которой не существует. В справочнике они остаются:
     * на них могут быть генерации прежних выпусков.
     *
     * @return Builder<AudioVoice>
     */
    private function voices(?string $modelCode, bool $force): Builder
    {
        $voices = AudioVoice::query()
            ->with('audioModel')
            ->whereHas(relation: 'audioModel', callback: static function (Builder $models) use ($modelCode): void {
                $models->whereNotNull('voice_field');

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

        $previewPath = $this->mp3Converter->mp3Of($download->path);

        if ($previewPath === null) {
            @unlink($download->path);

            return AudioVoicePreviewState::Pending;
        }

        $this->storePreview(voice: $voice, path: $previewPath);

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

        foreach ($this->priceRules->fixedFieldsOf($audioModel->model_code) as $field) {
            $parameters[] = new MediaParameterData(name: $field->name, value: $field->value, form: $field->form);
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
     *
     * Файл приходит уже приведённым к mp3: под расширением mp3 образец лежит
     * в медиатеке, отдаётся плеером формы и качается браузером, а формат
     * ответа провайдер выбирает сам — Inworld отвечает на ту же просьбу WAV.
     */
    private function storePreview(AudioVoice $voice, string $path): void
    {
        try {
            $voice->addMedia($path)
                ->usingFileName(self::PREVIEW_FILE_NAME)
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
        return 'audio-voices:preview'
            .' {--model= : Ограничить одной моделью каталога}'
            .' {--limit= : Сколько голосов снять за запуск; по умолчанию '.self::DEFAULT_BATCH_LIMIT.'}'
            .' {--force : Переснять готовые образцы}';
    }

    public function getCommandDescription(): string
    {
        return 'Снять образцы звучания голосов озвучки';
    }

    public function getCommandHelp(): string
    {
        return 'Каждый образец — платный запрос к провайдеру, поэтому за один запуск'
            .' снимается не больше '.self::DEFAULT_BATCH_LIMIT.' голосов.'
            .' Команда говорит, сколько голосов осталось: повторный запуск продолжает с того же места,'
            .' а большая партия задаётся пределом явно — `--limit=200`.'
            .' Предел меньше одного оставляет обход без работы, а предел, целым числом не являющийся,'
            .' останавливает команду: молча снятые двадцать образцов стоили бы денег.'
            .' По той же причине останавливает команду и пустой довод модели: `--model=` без значения'
            .' означал бы весь каталог, а вместе с `--force` — пересъёмку готовых образцов.';
    }

    public function asCommand(Command $command): int
    {
        $modelCode = $command->option('model');

        if (is_string($modelCode) && trim($modelCode) === '') {
            $command->error(
                'Модель задаётся кодом каталога, а задан пустой довод --model=.'
                .' Образцы не снимались: пустой довод означал бы весь каталог,'
                .' а каждый образец — платный запрос к провайдеру.',
            );

            return Command::FAILURE;
        }

        $option = $command->option('limit');
        $limit = self::DEFAULT_BATCH_LIMIT;

        if (is_string($option)) {
            $given = filter_var(value: $option, filter: FILTER_VALIDATE_INT);

            if ($given === false) {
                $command->error(sprintf(
                    'Предел задаётся целым числом, а задано «%s». Образцы не снимались:'
                    .' каждый из них — платный запрос к провайдеру.',
                    $option,
                ));

                return Command::FAILURE;
            }

            $limit = $given;
        }

        $result = $this->handle(
            modelCode: is_string($modelCode) ? $modelCode : null,
            force: (bool) $command->option('force'),
            limit: $limit,
        );

        $command->info(sprintf(
            'Образцы сняты: готово %d, не поддерживается %d, отложено %d.',
            $result->ready,
            $result->unsupported,
            $result->skipped,
        ));

        if ($result->remaining > 0) {
            $command->info(sprintf(
                'Осталось голосов без образца: %d. Повторите запуск или задайте предел явно: --limit=%d.',
                $result->remaining,
                $result->remaining,
            ));
        }

        return Command::SUCCESS;
    }
}

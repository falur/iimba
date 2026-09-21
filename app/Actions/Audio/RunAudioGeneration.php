<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Data\Provider\MediaGenerationRequestData;
use App\Data\Provider\MediaParameterData;
use App\Data\Provider\MediaSourceFileData;
use App\Enums\MediaFailureReason;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Enums\MediaParameterForm;
use App\Enums\QueueName;
use App\Integrations\Contracts\MediaProvider;
use App\Models\AudioGeneration;
use App\Models\AudioVoice;
use App\Support\AudioPriceRules;
use App\Support\MediaGenerationWatch;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Задача выполнения: отправляет запрос провайдеру, сохраняет идентификатор
 * запроса и ставит задачу опроса. Запись читается по идентификатору и берётся
 * под блокировкой — генерация, отменённая до старта, запроса провайдеру
 * не отправляет, а исчезнувшая завершает задачу молча.
 *
 * Имена полей запрос берёт из записи каталога: основной текст, запись,
 * текст песни, голос и длительность у аудио-моделей называются по-разному,
 * а голос бывает вложен в объект настроек. Длительность уходит в той единице,
 * которую объявила схема. Сверх этого уходят значения, без которых запрос
 * не выполнится или выполнится дороже объявленного: формат результата
 * и число результатов за запуск задаёт приложение.
 *
 * У расшифровки основного текста нет вовсе: наружу уходит содержимое
 * загруженной записи полем, объявленным записью каталога. Ни имени файла,
 * ни адреса хранилища провайдер при этом не получает.
 */
final class RunAudioGeneration
{
    use AsAction;

    /** Срок задачи: длиннее таймаута запроса к провайдеру. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 120;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly ConnectionInterface $connection,
        private readonly PollAudioGeneration $pollAudioGeneration,
        private readonly FailAudioGeneration $failAudioGeneration,
        private readonly AudioPriceRules $priceRules,
        private readonly MediaGenerationWatch $watch,
        private readonly FilesystemFactory $filesystem,
        private readonly Config $config,
    ) {}

    public function handle(int $generationId): void
    {
        $generation = $this->take($generationId);

        if (! $generation instanceof AudioGeneration) {
            return;
        }

        $submission = $this->mediaProvider->submitGeneration($this->providerRequest($generation));

        if (! $submission->isSubmitted || $submission->requestId === null) {
            $this->failAudioGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($submission->failureReason),
            );

            return;
        }

        $generation->provider_request_id = $submission->requestId;
        $generation->save();

        $this->pollAudioGeneration->dispatchJob($generation);
    }

    /**
     * Взять генерацию в работу и вернуть её заблокированной. Одновременные
     * отмена и старт разрешаются в пользу того, кто занял блокировку первым;
     * генерация не в очереди и исчезнувшая запись дают `null`.
     */
    private function take(int $generationId): ?AudioGeneration
    {
        return $this->connection->transaction(function () use ($generationId): ?AudioGeneration {
            $locked = AudioGeneration::query()
                ->whereKey($generationId)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof AudioGeneration || $locked->status !== MediaGenerationStatus::Queued) {
                return null;
            }

            $locked->status = MediaGenerationStatus::Running;
            $locked->started_at = now();
            $locked->save();

            return $locked;
        });
    }

    /**
     * Запрос к провайдеру: основной текст своим полем, содержимое загруженной
     * записи своим и значения остальных полей. Ничего, что связывало бы
     * запрос с пользователем, в него не входит.
     */
    private function providerRequest(AudioGeneration $generation): MediaGenerationRequestData
    {
        $promptField = $generation->audioModel->prompt_field;

        return new MediaGenerationRequestData(
            modelCode: $generation->audioModel->model_code,
            prompt: $promptField === null ? '' : $generation->prompt,
            parameters: $this->providerParameters($generation),
            sourceFile: $this->sourceFile($generation),
            sourceFileField: $generation->audioModel->source_file_field,
            promptField: $promptField ?? MediaGenerationRequestData::DEFAULT_PROMPT_FIELD,
        );
    }

    /**
     * Содержимое загруженной записи. Наружу уходит только оно: ни имени
     * файла, ни адреса хранилища провайдер не получает.
     */
    private function sourceFile(AudioGeneration $generation): ?MediaSourceFileData
    {
        $media = $generation->sourceAudio();

        if (! $media instanceof Media) {
            return null;
        }

        $contents = $this->filesystem->disk($media->disk)->get($media->getPathRelativeToRoot());

        if (! is_string($contents) || $contents === '') {
            return null;
        }

        return new MediaSourceFileData(
            mimeType: $media->mime_type ?? 'application/octet-stream',
            contents: $contents,
        );
    }

    /**
     * Поля запроса сверх основного текста: текст песни, голос, длительность
     * в единице поля и значения, которые приложение шлёт всегда.
     *
     * @return array<int, MediaParameterData>
     */
    private function providerParameters(AudioGeneration $generation): array
    {
        $audioModel = $generation->audioModel;
        $parameters = [];

        if ($audioModel->lyrics_field !== null && $generation->lyrics !== null) {
            $parameters[] = new MediaParameterData(
                name: $audioModel->lyrics_field,
                value: $generation->lyrics,
                form: MediaParameterForm::Text,
            );
        }

        $voice = $generation->audioVoice;

        if ($audioModel->voice_field !== null && $voice instanceof AudioVoice) {
            $parameters[] = new MediaParameterData(
                name: $audioModel->voice_field,
                value: $voice->voice_id,
                form: MediaParameterForm::Text,
            );
        }

        if ($audioModel->offersDuration() && $generation->duration_seconds !== null) {
            $parameters[] = new MediaParameterData(
                name: (string) $audioModel->duration_field,
                value: (string) $audioModel->duration_unit?->fromSeconds($generation->duration_seconds),
                form: MediaParameterForm::Number,
            );
        }

        foreach ($this->priceRules->fixedFieldsOf($audioModel->model_code) as $field => $value) {
            $parameters[] = new MediaParameterData(name: $field, value: $value, form: MediaParameterForm::Auto);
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

    /**
     * Поставить выполнение генерации в очередь и присмотреть за ней на срок
     * этой задачи: погибнув, она даст отметке протухнуть, и сторож поставит
     * задачу заново.
     */
    public function dispatchJob(AudioGeneration $generation): void
    {
        $this->watch->mark(
            kind: MediaGenerationKind::Audio,
            generationId: $generation->id,
            seconds: self::JOB_TIMEOUT_SECONDS + $this->config->integer('fal.watch.grace'),
        );

        self::dispatch($generation->id);
    }

    /**
     * Задача разбирается очередью аудио: всплеск соседнего домена
     * её воркеров не занимает. Повторных попыток нет: отказ провайдера —
     * это исход генерации, а не сбой задачи.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Audio->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    public function asJob(int $generationId): void
    {
        $this->handle($generationId);
    }
}

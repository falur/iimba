<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Data\Provider\MediaGenerationRequestData;
use App\Data\Provider\MediaParameterData;
use App\Data\Provider\MediaSourceFileData;
use App\Data\Video\VideoModelParameterData;
use App\Enums\MediaFailureReason;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Enums\MediaParameterForm;
use App\Enums\QueueName;
use App\Integrations\Contracts\MediaProvider;
use App\Models\VideoGeneration;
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
 * не отправляет, а исчезнувшая завершает задачу молча. Генерация, удержание
 * под которую уже снято по истечении срока, провайдеру тоже не уходит:
 * платить за работу, которую пользователю не выставить, незачем.
 */
final class RunVideoGeneration
{
    use AsAction;

    /** Срок задачи: длиннее таймаута запроса к провайдеру. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 120;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly ConnectionInterface $connection,
        private readonly FilesystemFactory $filesystem,
        private readonly PollVideoGeneration $pollVideoGeneration,
        private readonly FailVideoGeneration $failVideoGeneration,
        private readonly MediaGenerationWatch $watch,
        private readonly Config $config,
    ) {}

    public function handle(int $generationId): void
    {
        $generation = $this->take($generationId);

        if (! $generation instanceof VideoGeneration) {
            return;
        }

        if ($generation->hasReleasedHold()) {
            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::HoldExpired,
            );

            return;
        }

        $submission = $this->mediaProvider->submitGeneration($this->providerRequest($generation));

        if (! $submission->isSubmitted || $submission->requestId === null) {
            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($submission->failureReason),
            );

            return;
        }

        $generation->provider_request_id = $submission->requestId;
        $generation->save();

        $this->pollVideoGeneration->dispatchJob($generation);
    }

    /**
     * Взять генерацию в работу и вернуть её заблокированной. Одновременные
     * отмена и старт разрешаются в пользу того, кто занял блокировку первым;
     * генерация не в очереди и исчезнувшая запись дают `null`.
     */
    private function take(int $generationId): ?VideoGeneration
    {
        return $this->connection->transaction(function () use ($generationId): ?VideoGeneration {
            $locked = VideoGeneration::query()
                ->whereKey($generationId)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof VideoGeneration || $locked->status !== MediaGenerationStatus::Queued) {
                return null;
            }

            $locked->status = MediaGenerationStatus::Running;
            $locked->started_at = now();
            $locked->save();

            return $locked;
        });
    }

    /**
     * Запрос к провайдеру: промпт, значения параметров и содержимое исходного
     * файла. Ничего, что связывало бы запрос с пользователем, в него не входит.
     */
    private function providerRequest(VideoGeneration $generation): MediaGenerationRequestData
    {
        return new MediaGenerationRequestData(
            modelCode: $generation->videoModel->model_code,
            prompt: $generation->prompt,
            parameters: $this->providerParameters($generation),
            sourceFile: $this->sourceFile($generation),
            sourceFileField: $generation->videoModel->source_file_field,
        );
    }

    /**
     * Значения параметров в терминах провайдера. Форма каждого значения взята
     * из каталога: одну и ту же длительность один эндпоинт ждёт строкой,
     * другой числом.
     *
     * @return array<int, MediaParameterData>
     */
    private function providerParameters(VideoGeneration $generation): array
    {
        $parameters = [];

        foreach ($generation->parameters as $parameter) {
            $described = $generation->videoModel->parameter($parameter->name);

            $parameters[] = new MediaParameterData(
                name: $parameter->name->value,
                value: $parameter->value,
                form: $described instanceof VideoModelParameterData ? $described->form : MediaParameterForm::Auto,
            );
        }

        return $parameters;
    }

    /**
     * Исходный файл режима, которому он нужен: тип и содержимое файла
     * из объектного хранилища.
     */
    private function sourceFile(VideoGeneration $generation): ?MediaSourceFileData
    {
        $media = $generation->sourceFile();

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

    /**
     * Поставить выполнение генерации в очередь и присмотреть за ней на срок
     * этой задачи: погибнув, она даст отметке протухнуть, и сторож поставит
     * задачу заново.
     */
    public function dispatchJob(VideoGeneration $generation): void
    {
        $this->watch->mark(
            kind: MediaGenerationKind::Video,
            generationId: $generation->id,
            seconds: self::JOB_TIMEOUT_SECONDS + $this->config->integer('fal.watch.grace'),
        );

        self::dispatch($generation->id);
    }

    /**
     * Задача разбирается очередью видео: всплеск соседнего домена
     * её воркеров не занимает. Повторных попыток нет: отказ провайдера —
     * это исход генерации, а не сбой задачи.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Video->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    public function asJob(int $generationId): void
    {
        $this->handle($generationId);
    }
}

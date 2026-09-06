<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\Provider\MediaGenerationRequestData;
use App\Data\Provider\MediaSourceImageData;
use App\Enums\ImageGenerationFailureReason;
use App\Enums\ImageGenerationStatus;
use App\Enums\MediaFailureReason;
use App\Integrations\Contracts\MediaProvider;
use App\Models\ImageGeneration;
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
 */
final class RunImageGeneration
{
    use AsAction;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly ConnectionInterface $connection,
        private readonly FilesystemFactory $filesystem,
        private readonly PollImageGeneration $pollImageGeneration,
        private readonly FailImageGeneration $failImageGeneration,
    ) {}

    public function handle(int $generationId): void
    {
        $generation = $this->take($generationId);

        if (! $generation instanceof ImageGeneration) {
            return;
        }

        $submission = $this->mediaProvider->submitImageGeneration($this->providerRequest($generation));

        if (! $submission->isSubmitted || $submission->requestId === null) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($submission->failureReason),
            );

            return;
        }

        $generation->provider_request_id = $submission->requestId;
        $generation->save();

        $this->pollImageGeneration->dispatchJob($generation);
    }

    /**
     * Взять генерацию в работу и вернуть её заблокированной. Одновременные
     * отмена и старт разрешаются в пользу того, кто занял блокировку первым;
     * генерация не в очереди и исчезнувшая запись дают `null`.
     */
    private function take(int $generationId): ?ImageGeneration
    {
        return $this->connection->transaction(function () use ($generationId): ?ImageGeneration {
            $locked = ImageGeneration::query()
                ->whereKey($generationId)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof ImageGeneration || $locked->status !== ImageGenerationStatus::Queued) {
                return null;
            }

            $locked->status = ImageGenerationStatus::Running;
            $locked->started_at = now();
            $locked->save();

            return $locked;
        });
    }

    /**
     * Запрос к провайдеру: промпт, значения параметров и содержимое исходного
     * файла. Ничего, что связывало бы запрос с пользователем, в него не входит.
     */
    private function providerRequest(ImageGeneration $generation): MediaGenerationRequestData
    {
        $parameters = [];

        foreach ($generation->parameters as $parameter) {
            $parameters[] = $parameter;
        }

        return new MediaGenerationRequestData(
            modelCode: $generation->imageModel->model_code,
            prompt: $generation->prompt,
            parameters: $parameters,
            imagesCount: $generation->images_count,
            sourceImage: $this->sourceImage($generation),
            sourceImageField: $generation->imageModel->source_image_field,
        );
    }

    /**
     * Исходное изображение режима изменения: тип и содержимое файла
     * из объектного хранилища.
     */
    private function sourceImage(ImageGeneration $generation): ?MediaSourceImageData
    {
        $media = $generation->sourceImage();

        if (! $media instanceof Media) {
            return null;
        }

        $contents = $this->filesystem->disk($media->disk)->get($media->getPathRelativeToRoot());

        if (! is_string($contents) || $contents === '') {
            return null;
        }

        return new MediaSourceImageData(mimeType: $media->mime_type ?? 'image/jpeg', contents: $contents);
    }

    /**
     * Причина отказа провайдера в терминах генерации.
     */
    private function failureReason(?MediaFailureReason $reason): ImageGenerationFailureReason
    {
        return match ($reason) {
            MediaFailureReason::ProxyUnavailable => ImageGenerationFailureReason::ProxyUnavailable,
            MediaFailureReason::Timeout => ImageGenerationFailureReason::Timeout,
            default => ImageGenerationFailureReason::ProviderError,
        };
    }

    /**
     * Поставить выполнение генерации в очередь.
     */
    public function dispatchJob(ImageGeneration $generation): void
    {
        self::dispatch($generation->id);
    }

    /**
     * Повторных попыток нет: отказ провайдера — это исход генерации,
     * а не сбой задачи. Срок задачи длиннее таймаута запроса к провайдеру.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->setTries(1)->setTimeout(120);
    }

    public function asJob(int $generationId): void
    {
        $this->handle($generationId);
    }
}

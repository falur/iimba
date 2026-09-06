<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Actions\Billing\SettleHold;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImageSizeData;
use App\Data\Provider\MediaImageData;
use App\Enums\ImageGenerationFailureReason;
use App\Enums\ImageGenerationStatus;
use App\Enums\MediaFailureReason;
use App\Integrations\Contracts\MediaProvider;
use App\Models\ImageGeneration;
use App\Support\ApplicationSettings;
use App\Support\ImagePricing;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Завершение генерации: результат скачивается, сохраняется в собственную
 * коллекцию, и в одной транзакции удержание закрывается, а списывается
 * фактическая стоимость — по фактическому числу изображений и их фактическим
 * размерам. Если удержание к этому моменту уже закрыто по истечении срока,
 * повторное не создаётся: списывается только фактическая стоимость.
 *
 * Ключ идемпотентности не даёт повторной доставке задачи списать дважды.
 */
final class CompleteImageGeneration
{
    use AsAction;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly SettleHold $settleHold,
        private readonly FailImageGeneration $failImageGeneration,
        private readonly ApplicationSettings $settings,
        private readonly ConnectionInterface $connection,
    ) {}

    public function handle(int $generationId): void
    {
        $generation = ImageGeneration::query()->find($generationId);

        if (! $generation instanceof ImageGeneration) {
            return;
        }

        if ($generation->status->isFinished() || $generation->provider_request_id === null) {
            return;
        }

        $result = $this->mediaProvider->imageRequestResult(
            modelCode: $generation->imageModel->model_code,
            requestId: $generation->provider_request_id,
        );

        if (! $result->isCompleted) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($result->failureReason),
            );

            return;
        }

        $contents = $this->download($result->images);

        if ($contents === null) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: ImageGenerationFailureReason::DownloadFailed,
            );

            return;
        }

        $this->storeImages(generation: $generation, images: $result->images, contents: $contents);
        $this->settle(generation: $generation, images: $result->images);
    }

    /**
     * Содержимое всех изображений результата или `null`, если хотя бы одно
     * не скачалось: платить за половину результата пользователь не должен.
     *
     * @param  array<int, MediaImageData>  $images
     * @return array<int, string>|null
     */
    private function download(array $images): ?array
    {
        $contents = [];

        foreach ($images as $image) {
            $downloaded = $this->mediaProvider->downloadImage($image->url);

            if ($downloaded === null) {
                return null;
            }

            $contents[] = $downloaded;
        }

        return $contents;
    }

    /**
     * @param  array<int, MediaImageData>  $images
     * @param  array<int, string>  $contents
     */
    private function storeImages(ImageGeneration $generation, array $images, array $contents): void
    {
        foreach ($contents as $index => $content) {
            $generation->addMediaFromString($content)
                ->usingFileName($this->fileName(index: $index, image: $images[$index]))
                ->withCustomProperties([ImageGeneration::PIXELS_PROPERTY => $images[$index]->pixels()])
                ->toMediaCollection(ImageGeneration::RESULT_COLLECTION);
        }
    }

    /**
     * Имя файла результата. Имя провайдера не переносится: наружу оно и так
     * не уходит, а путь в хранилище строится по идентификатору записи медиатеки.
     */
    private function fileName(int $index, MediaImageData $image): string
    {
        $path = parse_url(url: $image->url, component: PHP_URL_PATH);
        $extension = is_string($path) ? pathinfo(path: $path, flags: PATHINFO_EXTENSION) : '';

        return sprintf('result-%d.%s', $index + 1, $extension !== '' ? $extension : 'png');
    }

    /**
     * Расчёт с пользователем: удержание закрывается, списывается фактическая
     * стоимость по фактическому результату — числу изображений, их размерам
     * и правилу расчёта модели.
     *
     * @param  array<int, MediaImageData>  $images
     */
    private function settle(ImageGeneration $generation, array $images): void
    {
        $imageModel = $generation->imageModel;
        $rule = $imageModel->price_rule;

        if (! $rule instanceof ImagePriceRuleData) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: ImageGenerationFailureReason::ProviderError,
            );

            return;
        }

        $costThousandths = ImagePricing::costThousandths(
            rule: $rule,
            images: array_map(
                static fn (MediaImageData $image): ImageSizeData => new ImageSizeData(
                    width: $image->width,
                    height: $image->height,
                ),
                $images,
            ),
            parameters: $this->parametersOf($generation),
            inputPixels: $generation->sourceImagePixels(),
        );

        $providerCost = ImagePricing::providerCost($costThousandths);
        $chargedAmount = ImagePricing::amount(
            costThousandths: $costThousandths,
            markupPercent: $imageModel->markupPercent($this->settings->defaultMarkupPercent()),
        );

        $this->connection->transaction(function () use ($generation, $providerCost, $chargedAmount): void {
            $locked = ImageGeneration::query()
                ->whereKey($generation->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof ImageGeneration || $locked->status->isFinished()) {
                return;
            }

            $locked->status = ImageGenerationStatus::Succeeded;
            $locked->provider_cost = $providerCost;
            $locked->charged_amount = $chargedAmount;
            $locked->finished_at = now();
            $locked->save();

            $this->settleHold->handle(
                user: $locked->user,
                hold: $locked->activeHold(),
                chargedAmount: $chargedAmount,
                providerCost: $providerCost,
                idempotencyKey: 'image-generation:'.$locked->id.':settle',
                subject: $locked,
            );
        });
    }

    /**
     * Выбранные значения параметров генерации.
     *
     * @return array<int, ImageGenerationParameterData>
     */
    private function parametersOf(ImageGeneration $generation): array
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
    private function failureReason(?MediaFailureReason $reason): ImageGenerationFailureReason
    {
        return match ($reason) {
            MediaFailureReason::ProxyUnavailable => ImageGenerationFailureReason::ProxyUnavailable,
            MediaFailureReason::Timeout => ImageGenerationFailureReason::Timeout,
            default => ImageGenerationFailureReason::ProviderError,
        };
    }
}

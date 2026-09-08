<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Actions\Billing\SettleHold;
use App\Data\Billing\BillingUnitsData;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImageSizeData;
use App\Data\Provider\MediaFileData;
use App\Enums\MediaFailureReason;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use App\Integrations\Contracts\MediaProvider;
use App\Models\ImageGeneration;
use App\Support\ImagePricing;
use App\Support\ImageSizeCalculator;
use App\Support\MediaPricing;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Завершение генерации: результат скачивается, сохраняется в собственную
 * коллекцию, и в одной транзакции удержание закрывается, а списывается
 * фактическая стоимость — по фактическому числу изображений и их размерам.
 *
 * Размер читается из самих скачанных байтов, а не из ответа провайдера
 * и не из выбранных параметров: провайдер вправе молча вернуть другой размер,
 * и платить нужно за то, что действительно пришло. Нечитаемый файл генерацию
 * не отменяет — размер берётся объявленный, а деградация уходит в журнал.
 *
 * Если удержание к этому моменту уже закрыто по истечении срока, повторное
 * не создаётся: списывается только фактическая стоимость.
 *
 * Ключ идемпотентности не даёт повторной доставке задачи списать дважды.
 */
final class CompleteImageGeneration
{
    use AsAction;

    /** Размер-заглушка для моделей, у которых цена от площади не зависит. */
    private const int NEUTRAL_SIDE = 1;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly SettleHold $settleHold,
        private readonly FailImageGeneration $failImageGeneration,
        private readonly ConnectionInterface $connection,
        private readonly LoggerInterface $logger,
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

        $result = $this->mediaProvider->requestResult(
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

        $contents = $this->download($result->files);

        if ($contents === null) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::DownloadFailed,
            );

            return;
        }

        $sizes = $this->sizesOf(generation: $generation, contents: $contents);

        if ($sizes === null) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::ProviderError,
            );

            return;
        }

        $this->storeImages(generation: $generation, images: $result->files, sizes: $sizes, contents: $contents);
        $this->settle(generation: $generation, sizes: $sizes);
    }

    /**
     * Размеры изображений результата, прочитанные из скачанных байтов. Размер
     * сохраняется вместе с файлом и становится входной площадью, когда
     * результат отправляют на изменение, поэтому нейтральным он подменяется
     * только там, где из параметров не следует и самой модели не нужен.
     * `null` — размер нужен, но неизвестен: фактическую стоимость посчитать
     * нечем.
     *
     * @param  array<int, string>  $contents
     * @return array<int, ImageSizeData>|null
     */
    private function sizesOf(ImageGeneration $generation, array $contents): ?array
    {
        $declared = ImageSizeCalculator::resolve(
            parameters: $this->parametersOf($generation),
            limits: $generation->imageModel->size_limits,
        );

        if (! $declared instanceof ImageSizeData && ! $generation->imageModel->requiresImageSize()) {
            $declared = new ImageSizeData(width: self::NEUTRAL_SIDE, height: self::NEUTRAL_SIDE);
        }

        $sizes = [];
        $unreadable = false;

        foreach ($contents as $content) {
            $size = $this->sizeOfFile($content);

            if ($size instanceof ImageSizeData) {
                $sizes[] = $size;

                continue;
            }

            if (! $declared instanceof ImageSizeData) {
                return null;
            }

            $unreadable = true;
            $sizes[] = $declared;
        }

        if ($unreadable) {
            $this->logger->warning(message: 'Размер результата из файла не прочитан, списание идёт по объявленному.', context: [
                'generation_id' => $generation->id,
                'model_code' => $generation->imageModel->model_code,
            ]);
        }

        return $sizes;
    }

    /**
     * Размер изображения из его байтов или `null`, если формат файла средствами
     * PHP не читается.
     */
    private function sizeOfFile(string $contents): ?ImageSizeData
    {
        $size = @getimagesizefromstring($contents);

        if (! is_array($size) || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        return new ImageSizeData(width: $size[0], height: $size[1]);
    }

    /**
     * Содержимое всех изображений результата или `null`, если хотя бы одно
     * не скачалось: платить за половину результата пользователь не должен.
     *
     * @param  array<int, MediaFileData>  $images
     * @return array<int, string>|null
     */
    private function download(array $images): ?array
    {
        $contents = [];

        foreach ($images as $image) {
            $downloaded = $this->mediaProvider->downloadFile($image->url);

            if ($downloaded === null) {
                return null;
            }

            $contents[] = $downloaded;
        }

        return $contents;
    }

    /**
     * @param  array<int, MediaFileData>  $images
     * @param  array<int, ImageSizeData>  $sizes
     * @param  array<int, string>  $contents
     */
    private function storeImages(ImageGeneration $generation, array $images, array $sizes, array $contents): void
    {
        foreach ($contents as $index => $content) {
            $generation->addMediaFromString($content)
                ->usingFileName($this->fileName(index: $index, image: $images[$index]))
                ->withCustomProperties([ImageGeneration::PIXELS_PROPERTY => $sizes[$index]->pixels()])
                ->toMediaCollection(ImageGeneration::RESULT_COLLECTION);
        }
    }

    /**
     * Имя файла результата. Имя провайдера не переносится: наружу оно и так
     * не уходит, а путь в хранилище строится по идентификатору записи медиатеки.
     */
    private function fileName(int $index, MediaFileData $image): string
    {
        $path = parse_url(url: $image->url, component: PHP_URL_PATH);
        $extension = is_string($path) ? pathinfo(path: $path, flags: PATHINFO_EXTENSION) : '';

        return sprintf('result-%d.%s', $index + 1, $extension !== '' ? $extension : 'png');
    }

    /**
     * Расчёт с пользователем: удержание закрывается, списывается фактическая
     * стоимость по фактическому результату — числу изображений, их размерам,
     * формуле модели и цене провайдера за единицу. Наценка берётся сохранённая
     * при запуске: изменённая после запуска, она уже начатую операцию
     * не пересчитывает. Генерация на модели, стоимость которой посчитать
     * нечем, завершается отказом с полным возвратом удержания.
     *
     * @param  array<int, ImageSizeData>  $sizes
     */
    private function settle(ImageGeneration $generation, array $sizes): void
    {
        $rule = $generation->imageModel->price_rule;
        $unitPrice = $generation->imageModel->unitPrice();

        $units = $rule instanceof ImagePriceRuleData
            ? ImagePricing::units(
                rule: $rule,
                images: $sizes,
                parameters: $this->parametersOf($generation),
                inputPixels: $generation->sourceImagePixels(),
                prompt: $generation->prompt,
            )
            : null;

        if (! $units instanceof BillingUnitsData || $unitPrice === null) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::ProviderError,
            );

            return;
        }

        $costThousandths = MediaPricing::costThousandths(units: $units, unitPrice: $unitPrice);
        $providerCost = MediaPricing::providerCost($costThousandths);
        $chargedAmount = MediaPricing::amount(
            costThousandths: $costThousandths,
            markupPercent: $generation->markup_percent,
        );

        $this->connection->transaction(function () use ($generation, $providerCost, $chargedAmount): void {
            $locked = ImageGeneration::query()
                ->whereKey($generation->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof ImageGeneration || $locked->status->isFinished()) {
                return;
            }

            $locked->status = MediaGenerationStatus::Succeeded;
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
    private function failureReason(?MediaFailureReason $reason): MediaGenerationFailureReason
    {
        return match ($reason) {
            MediaFailureReason::ProxyUnavailable => MediaGenerationFailureReason::ProxyUnavailable,
            MediaFailureReason::Timeout => MediaGenerationFailureReason::Timeout,
            default => MediaGenerationFailureReason::ProviderError,
        };
    }
}

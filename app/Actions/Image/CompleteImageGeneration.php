<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Actions\Billing\SettleHold;
use App\Actions\Telegram\NotifyGenerationFinished;
use App\Data\Billing\BillingUnitsData;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImageSizeData;
use App\Data\Provider\MediaFileData;
use App\Enums\MediaFailureReason;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Integrations\Contracts\MediaProvider;
use App\Models\ImageGeneration;
use App\Support\ImagePricing;
use App\Support\ImageSizeCalculator;
use App\Support\MediaGenerationLock;
use App\Support\MediaPricing;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Завершение генерации: результат скачивается, сохраняется в собственную
 * коллекцию, и в одной транзакции удержание закрывается, а списывается
 * фактическая стоимость — по фактическому числу изображений и их размерам.
 *
 * Размер читается из самого скачанного файла, а не из ответа провайдера
 * и не из выбранных параметров: провайдер вправе молча вернуть другой размер,
 * и платить нужно за то, что действительно пришло. Нечитаемый файл генерацию
 * не отменяет — размер берётся объявленный, а деградация уходит в журнал.
 *
 * Если удержание к этому моменту уже закрыто по истечении срока, повторное
 * не создаётся: списывается только фактическая стоимость.
 *
 * Ключ идемпотентности не даёт повторной доставке задачи списать дважды.
 *
 * Всё завершение идёт под именованной блокировкой на эту генерацию: файлы
 * результата прикрепляются до транзакции со списанием, поэтому два
 * одновременных завершения успели бы прикрепить две копии результата прежде,
 * чем блокировка внутри транзакции отсекла бы двойное списание. Не получивший
 * блокировку опрос выходит молча, не обращаясь к провайдеру.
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
        private readonly MediaGenerationLock $generationLock,
        private readonly NotifyGenerationFinished $notifyGenerationFinished,
    ) {}

    public function handle(int $generationId): void
    {
        $lock = $this->generationLock->completion(
            kind: MediaGenerationKind::Image,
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
            if ($result->failureReason?->isConnectionFailure() === true) {
                return;
            }

            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($result->failureReason),
            );

            return;
        }

        $paths = $this->download($result->files);

        if ($paths instanceof MediaFailureReason) {
            if ($paths->isConnectionFailure()) {
                return;
            }

            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($paths),
            );

            return;
        }

        $sizes = $this->sizesOf(generation: $generation, paths: $paths);

        if ($sizes === null) {
            $this->discard($paths);

            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::ProviderError,
            );

            return;
        }

        $this->storeImages(generation: $generation, images: $result->files, sizes: $sizes, paths: $paths);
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
     * @param  array<int, string>  $paths  пути к скачанным файлам результата
     * @return array<int, ImageSizeData>|null
     */
    private function sizesOf(ImageGeneration $generation, array $paths): ?array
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

        foreach ($paths as $path) {
            $size = $this->sizeOfFile($path);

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
     * Размер изображения из скачанного файла или `null`, если его формат
     * средствами PHP не читается.
     */
    private function sizeOfFile(string $path): ?ImageSizeData
    {
        $size = @getimagesize($path);

        if (! is_array($size) || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        return new ImageSizeData(width: $size[0], height: $size[1]);
    }

    /**
     * Пути к скачанным файлам всех изображений результата или причина отказа,
     * если хотя бы одно не скачалось: платить за половину результата
     * пользователь не должен. Уже скачанные файлы такого результата убираются.
     *
     * @param  array<int, MediaFileData>  $images
     * @return array<int, string>|MediaFailureReason
     */
    private function download(array $images): array|MediaFailureReason
    {
        $paths = [];

        foreach ($images as $image) {
            $download = $this->mediaProvider->downloadFile($image->url);

            if (! $download->isDownloaded || $download->path === null) {
                $this->discard($paths);

                return $download->failureReason ?? MediaFailureReason::ProviderError;
            }

            $paths[] = $download->path;
        }

        return $paths;
    }

    /**
     * Убрать временные файлы, которые в медиатеку не попали: иначе они остались
     * бы во временном каталоге воркера навсегда.
     *
     * @param  array<int, string>  $paths
     */
    private function discard(array $paths): void
    {
        foreach ($paths as $path) {
            @unlink($path);
        }
    }

    /**
     * Изображения результата в собственной коллекции генерации: скачанные
     * временные файлы переносятся в медиатеку. Не прикрепившиеся убираются.
     *
     * @param  array<int, MediaFileData>  $images
     * @param  array<int, ImageSizeData>  $sizes
     * @param  array<int, string>  $paths
     */
    private function storeImages(ImageGeneration $generation, array $images, array $sizes, array $paths): void
    {
        foreach ($paths as $index => $path) {
            try {
                $generation->addMedia($path)
                    ->usingFileName($this->fileName(index: $index, image: $images[$index]))
                    ->withCustomProperties([
                        ImageGeneration::PIXELS_PROPERTY => $sizes[$index]->pixels(),
                        ImageGeneration::WIDTH_PROPERTY => $sizes[$index]->width,
                        ImageGeneration::HEIGHT_PROPERTY => $sizes[$index]->height,
                    ])
                    ->toMediaCollection(ImageGeneration::RESULT_COLLECTION);
            } catch (Throwable $exception) {
                $this->discard(array_slice(array: $paths, offset: $index));

                throw $exception;
            }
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

        $settled = $this->connection->transaction(function () use ($generation, $providerCost, $chargedAmount): bool {
            $locked = ImageGeneration::query()
                ->whereKey($generation->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof ImageGeneration || $locked->status->isFinished()) {
                return false;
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

            return true;
        });

        if ($settled) {
            // Сообщение уходит только после фиксации транзакции списания
            // и судьбу генерации не меняет: его неудача не трогает ни статус,
            // ни списание, ни возврат удержания.
            $this->notifyGenerationFinished->handle(
                kind: MediaGenerationKind::Image,
                generationId: $generation->id,
            );
        }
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

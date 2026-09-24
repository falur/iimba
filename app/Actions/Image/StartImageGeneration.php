<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Actions\Billing\HoldFunds;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageGenerationRequestData;
use App\Data\Image\ImageGenerationStartResultData;
use App\Data\Image\ImageSizeData;
use App\Enums\ImageParameter;
use App\Enums\MediaGenerationStatus;
use App\Models\BalanceOperation;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\User;
use App\Support\ApplicationSettings;
use App\Support\ImageSizeCalculator;
use Illuminate\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;
use Spatie\LaravelData\DataCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Запуск генерации изображения. Последовательно проверяются три предусловия:
 * модель доступна для новых запросов, число незавершённых генераций меньше
 * предела, доступного баланса хватает на объявленную цену. Отказ возвращается
 * с причиной и её мерой и не оставляет ни записи генерации, ни операции
 * в журнале.
 *
 * При успехе в одной транзакции создаётся запись в статусе очереди, удерживается
 * объявленная цена и удержание связывается с генерацией. Исходное изображение
 * сохраняется следом — файл в объектном хранилище не должен зависеть
 * от исхода транзакции, — и генерация уходит в очередь на выполнение.
 */
final class StartImageGeneration
{
    use AsAction;

    public function __construct(
        private readonly HoldFunds $holdFunds,
        private readonly EstimateImageGenerationPrice $estimatePrice,
        private readonly RunImageGeneration $runImageGeneration,
        private readonly ApplicationSettings $settings,
        private readonly ConnectionInterface $connection,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(User $user, ImageGenerationRequestData $request): ImageGenerationStartResultData
    {
        $imageModel = ImageModel::query()->find($request->imageModelId);

        if (! $imageModel instanceof ImageModel || ! $imageModel->isAvailableForNewRequests()) {
            return ImageGenerationStartResultData::modelUnavailable();
        }

        $sourceImage = $this->sourceImage(user: $user, request: $request);

        if ($imageModel->mode->requiresSourceImage() && $request->sourceFile === null && ! $sourceImage instanceof Media) {
            return ImageGenerationStartResultData::sourceImageMissing();
        }

        $pendingCount = $user->pendingGenerationsCount();

        if ($pendingCount >= User::MAX_PENDING_GENERATIONS) {
            $this->logger->warning(message: 'Генерация не запущена: исчерпан предел одновременных генераций.', context: [
                'user_id' => $user->id,
                'pending_count' => $pendingCount,
            ]);

            return ImageGenerationStartResultData::concurrencyLimit($pendingCount);
        }

        $parameters = $this->fittedParameters(imageModel: $imageModel, parameters: $request->parameters);

        $amount = $this->estimatePrice->handle(
            imageModel: $imageModel,
            parameters: $parameters,
            imagesCount: $request->imagesCount,
            inputPixels: $this->sourcePixels(request: $request, sourceImage: $sourceImage),
            prompt: $request->prompt,
        );

        if ($amount === null) {
            return ImageGenerationStartResultData::modelUnavailable();
        }

        $result = $this->startWithHold(
            user: $user,
            imageModel: $imageModel,
            request: $request,
            parameters: $parameters,
            amount: $amount,
        );

        if ($result->isStarted && $result->generationId !== null) {
            $generation = ImageGeneration::query()->findOrFail($result->generationId);

            $this->storeSourceImage(generation: $generation, request: $request, sourceImage: $sourceImage);

            $this->runImageGeneration->dispatchJob($generation);
        }

        return $result;
    }

    /**
     * Выбранные параметры с размером, вписанным в ограничения модели. Дальше
     * от этого числа идут и запрос провайдеру, и история, и списание: провайдер
     * принимает явную пару сторон, а не пресет, и молча подгоняет размер
     * под свои ограничения, если их нарушить. Модель, задающая размер
     * соотношением сторон и разрешением, ничего не меняет.
     *
     * @param  array<int, ImageGenerationParameterData>  $parameters
     * @return array<int, ImageGenerationParameterData>
     */
    private function fittedParameters(ImageModel $imageModel, array $parameters): array
    {
        $size = ImageSizeCalculator::resolve(parameters: $parameters, limits: $imageModel->size_limits);

        if (! $size instanceof ImageSizeData || $imageModel->parameter(ImageParameter::ImageSize) === null) {
            return $parameters;
        }

        $fitted = [];

        foreach ($parameters as $parameter) {
            $fitted[] = $parameter->name === ImageParameter::ImageSize
                ? new ImageGenerationParameterData(
                    name: ImageParameter::ImageSize,
                    value: sprintf('%dx%d', $size->width, $size->height),
                )
                : $parameter;
        }

        return $fitted;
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
     *
     * @param  array<int, ImageGenerationParameterData>  $parameters  параметры с вписанным размером
     */
    private function startWithHold(
        User $user,
        ImageModel $imageModel,
        ImageGenerationRequestData $request,
        array $parameters,
        int $amount,
    ): ImageGenerationStartResultData {
        return $this->connection->transaction(function () use ($user, $imageModel, $request, $parameters, $amount): ImageGenerationStartResultData {
            $holdResult = $this->holdFunds->handle(
                user: $user,
                amount: $amount,
                idempotencyKey: 'image-generation:hold:'.Str::uuid()->toString(),
                expiresAt: now()->addMinutes($this->config->integer('billing.media_hold_lifetime_minutes')),
            );

            if (! $holdResult->isHeld) {
                return ImageGenerationStartResultData::insufficientFunds($holdResult->shortfallAmount);
            }

            $generation = new ImageGeneration;
            $generation->user_id = $user->id;
            $generation->image_model_id = $imageModel->id;
            $generation->mode = $imageModel->mode;
            $generation->status = MediaGenerationStatus::Queued;
            $generation->prompt = $request->prompt;
            $generation->parameters = new DataCollection(
                dataClass: ImageGenerationParameterData::class,
                items: $parameters,
            );
            $generation->images_count = $request->imagesCount;
            $generation->held_amount = $amount;
            $generation->markup_percent = $imageModel->markupPercent($this->settings->defaultMarkupPercent());
            $generation->save();

            $hold = BalanceOperation::query()->find($holdResult->operationId);

            if ($hold instanceof BalanceOperation) {
                $hold->subject()->associate($generation);
                $hold->save();
            }

            return ImageGenerationStartResultData::started(generationId: $generation->id, heldAmount: $amount);
        });
    }

    /**
     * Результат готовой генерации пользователя, отправленной на изменение.
     */
    private function sourceImage(User $user, ImageGenerationRequestData $request): ?Media
    {
        if ($request->sourceGenerationId === null) {
            return null;
        }

        $source = ImageGeneration::query()->find($request->sourceGenerationId);

        if (! $source instanceof ImageGeneration || ! $source->belongsToUser($user) || ! $source->isReusableAsSource()) {
            return null;
        }

        return $source->resultImages()->first();
    }

    /**
     * Площадь исходного изображения: её тарифицируют модели, считающие
     * мегапиксели входа.
     */
    private function sourcePixels(ImageGenerationRequestData $request, ?Media $sourceImage): int
    {
        if ($request->sourceFile !== null) {
            $size = getimagesize($request->sourceFile->getRealPath());

            return is_array($size) ? (int) $size[0] * (int) $size[1] : 0;
        }

        $pixels = $sourceImage?->getCustomProperty(ImageGeneration::PIXELS_PROPERTY);

        return is_int($pixels) && $pixels > 0 ? $pixels : 0;
    }

    /**
     * Исходное изображение сохраняется в собственную коллекцию генерации.
     * Результат чужой готовой генерации копируется, поэтому её удаление
     * новую генерацию не ломает.
     */
    private function storeSourceImage(ImageGeneration $generation, ImageGenerationRequestData $request, ?Media $sourceImage): void
    {
        if ($request->sourceFile !== null) {
            $size = getimagesize($request->sourceFile->getRealPath());

            $generation->addMedia($request->sourceFile)
                ->usingFileName('source.'.($request->sourceFile->guessExtension() ?? 'jpg'))
                ->withCustomProperties([
                    ImageGeneration::PIXELS_PROPERTY => is_array($size) ? (int) $size[0] * (int) $size[1] : 0,
                ])
                ->toMediaCollection(ImageGeneration::SOURCE_COLLECTION);

            return;
        }

        if ($sourceImage instanceof Media) {
            $sourceImage->copy(
                model: $generation,
                collectionName: ImageGeneration::SOURCE_COLLECTION,
                fileName: self::sourceFileName($sourceImage),
            );
        }
    }
}

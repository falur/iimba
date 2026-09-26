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
use App\Support\MediaFileExtension;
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
 * и платить нужно за то, что действительно пришло. Изображение в формате,
 * размер которого средствами языка не читается, генерацию не отменяет —
 * размер берётся объявленный, а деградация уходит в журнал.
 *
 * Скачанное, изображением не являющееся, результатом не становится: генерация
 * завершается отказом с полным возвратом удержания — как при сорвавшемся
 * скачивании, — а файлы не сохраняются, и довольно одного такого файла
 * из нескольких. Скачивание смотрит только на код ответа и размер тела,
 * поэтому досюда доходит и страница ошибки хранилища, и оборванная загрузка,
 * а сохранённый под именем png обломок пользователь оплатил бы как результат.
 * Формата при этом не требуется никакого: приложение его пользователю
 * не обещает.
 *
 * Генерация, удержание под которую к этому моменту уже снято по истечении
 * срока, до результата не доводится: она завершается отказом, а списания
 * не происходит. Списать после снятого удержания значило бы взять деньги
 * там, где пользователю уже сказали, что их вернули.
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

    /** Расширение файла результата, если тип скачанного файла приложению незнаком. */
    private const string FALLBACK_EXTENSION = 'png';

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly SettleHold $settleHold,
        private readonly FailImageGeneration $failImageGeneration,
        private readonly ConnectionInterface $connection,
        private readonly LoggerInterface $logger,
        private readonly MediaGenerationLock $generationLock,
        private readonly MediaFileExtension $fileExtension,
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

        if ($generation->hasReleasedHold()) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::HoldExpired,
            );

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

        $extensions = $this->extensionsOf($paths);

        if ($extensions === null) {
            $this->discard($paths);

            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::DownloadFailed,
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

        $this->storeImages(generation: $generation, sizes: $sizes, paths: $paths, extensions: $extensions);
        $this->settle(generation: $generation, sizes: $sizes);
    }

    /**
     * Расширения файлов результата, прочитанные из скачанных байтов, или
     * `null`, если хотя бы один скачанный файл изображением не является:
     * половину результата пользователь не оплачивает, а сохранённый под именем
     * png обломок принял бы за результат целиком. Формата при этом
     * не требуется никакого — приложение его пользователю не обещает.
     *
     * @param  array<int, string>  $paths  пути к скачанным файлам результата
     * @return array<int, string>|null
     */
    private function extensionsOf(array $paths): ?array
    {
        $extensions = [];

        foreach ($paths as $path) {
            $extension = $this->fileExtension->of(
                path: $path,
                kind: MediaGenerationKind::Image,
                fallback: self::FALLBACK_EXTENSION,
            );

            if ($extension === null) {
                return null;
            }

            $extensions[] = $extension;
        }

        return $extensions;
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
     * @param  array<int, ImageSizeData>  $sizes
     * @param  array<int, string>  $paths
     * @param  array<int, string>  $extensions  расширения из содержимого файлов
     */
    private function storeImages(ImageGeneration $generation, array $sizes, array $paths, array $extensions): void
    {
        foreach ($paths as $index => $path) {
            try {
                $generation->addMedia($path)
                    ->usingFileName($this->fileName(index: $index, extension: $extensions[$index]))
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
     * Расширение приходит прочитанным из содержимого файла, а не из адреса
     * провайдера: под ним изображение скачивает пользователь и под ним же его
     * наследует копия исходного файла в следующей генерации.
     */
    private function fileName(int $index, string $extension): string
    {
        return sprintf('result-%d.%s', $index + 1, $extension);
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
            MediaFailureReason::ContentRejected => MediaGenerationFailureReason::ContentRejected,
            default => MediaGenerationFailureReason::ProviderError,
        };
    }
}

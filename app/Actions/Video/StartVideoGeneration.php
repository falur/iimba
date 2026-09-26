<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Actions\Billing\HoldFunds;
use App\Data\Video\VideoGenerationParameterData;
use App\Data\Video\VideoGenerationRequestData;
use App\Data\Video\VideoGenerationStartResultData;
use App\Enums\MediaGenerationStatus;
use App\Models\BalanceOperation;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Models\VideoModel;
use App\Support\ApplicationSettings;
use Illuminate\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;
use Spatie\LaravelData\DataCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Запуск генерации видео. Последовательно проверяются предусловия: модель
 * доступна для новых запросов, режиму с исходным файлом он передан, длительность
 * известна, число незавершённых генераций обоих доменов меньше общего предела,
 * доступного баланса хватает на объявленную цену. Отказ возвращается с причиной
 * и её мерой и не оставляет ни записи генерации, ни операции в журнале.
 *
 * При успехе в одной транзакции создаётся запись в статусе очереди, удерживается
 * объявленная цена и удержание связывается с генерацией. Исходный файл
 * сохраняется следом — файл в объектном хранилище не должен зависеть от исхода
 * транзакции, — и генерация уходит в очередь на выполнение.
 */
final class StartVideoGeneration
{
    use AsAction;

    public function __construct(
        private readonly HoldFunds $holdFunds,
        private readonly EstimateVideoGenerationPrice $estimatePrice,
        private readonly RunVideoGeneration $runVideoGeneration,
        private readonly FindVideoSourceMedia $findSourceMedia,
        private readonly ResolveVideoDuration $resolveDuration,
        private readonly ApplicationSettings $settings,
        private readonly ConnectionInterface $connection,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(User $user, VideoGenerationRequestData $request): VideoGenerationStartResultData
    {
        $videoModel = VideoModel::query()->find($request->videoModelId);

        if (! $videoModel instanceof VideoModel || ! $videoModel->isAvailableForNewRequests()) {
            return VideoGenerationStartResultData::modelUnavailable();
        }

        $sourceMedia = $this->findSourceMedia->handle(
            user: $user,
            videoModel: $videoModel,
            sourceGenerationId: $request->sourceGenerationId,
        );

        if ($videoModel->mode->requiresSourceFile() && $request->sourceFile === null && ! $sourceMedia instanceof Media) {
            return VideoGenerationStartResultData::sourceFileMissing();
        }

        $durationSeconds = $this->resolveDuration->handle(
            videoModel: $videoModel,
            parameters: $request->parameters,
            sourceFile: $request->sourceFile,
            sourceMedia: $sourceMedia,
        );

        if ($durationSeconds === null) {
            return VideoGenerationStartResultData::modelUnavailable();
        }

        $pendingCount = $user->pendingGenerationsCount();

        if ($pendingCount >= User::MAX_PENDING_GENERATIONS) {
            $this->logger->warning(message: 'Генерация не запущена: исчерпан предел одновременных генераций.', context: [
                'user_id' => $user->id,
                'pending_count' => $pendingCount,
            ]);

            return VideoGenerationStartResultData::concurrencyLimit($pendingCount);
        }

        $amount = $this->estimatePrice->handle(
            videoModel: $videoModel,
            parameters: $request->parameters,
            durationSeconds: $durationSeconds,
        );

        if ($amount === null) {
            return VideoGenerationStartResultData::modelUnavailable();
        }

        $result = $this->startWithHold(
            user: $user,
            videoModel: $videoModel,
            request: $request,
            durationSeconds: $durationSeconds,
            amount: $amount,
        );

        if ($result->isStarted && $result->generationId !== null) {
            $generation = VideoGeneration::query()->findOrFail($result->generationId);

            $this->storeSourceFile(generation: $generation, request: $request, sourceMedia: $sourceMedia);

            $this->runVideoGeneration->dispatchJob($generation);
        }

        return $result;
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
     */
    private function startWithHold(
        User $user,
        VideoModel $videoModel,
        VideoGenerationRequestData $request,
        int $durationSeconds,
        int $amount,
    ): VideoGenerationStartResultData {
        return $this->connection->transaction(function () use ($user, $videoModel, $request, $durationSeconds, $amount): VideoGenerationStartResultData {
            $holdResult = $this->holdFunds->handle(
                user: $user,
                amount: $amount,
                idempotencyKey: 'video-generation:hold:'.Str::uuid()->toString(),
                expiresAt: now()->addMinutes($this->config->integer('billing.media_hold_lifetime_minutes')),
            );

            if (! $holdResult->isHeld) {
                return VideoGenerationStartResultData::insufficientFunds($holdResult->shortfallAmount);
            }

            $generation = new VideoGeneration;
            $generation->user_id = $user->id;
            $generation->video_model_id = $videoModel->id;
            $generation->mode = $videoModel->mode;
            $generation->status = MediaGenerationStatus::Queued;
            $generation->prompt = $request->prompt;
            $generation->parameters = new DataCollection(
                dataClass: VideoGenerationParameterData::class,
                items: $request->parameters,
            );
            $generation->duration_seconds = $durationSeconds;
            $generation->held_amount = $amount;
            $generation->markup_percent = $videoModel->markupPercent($this->settings->defaultMarkupPercent());
            $generation->save();

            $hold = BalanceOperation::query()->find($holdResult->operationId);

            if ($hold instanceof BalanceOperation) {
                $hold->subject()->associate($generation);
                $hold->save();
            }

            return VideoGenerationStartResultData::started(generationId: $generation->id, heldAmount: $amount);
        });
    }

    /**
     * Исходный файл сохраняется в собственную коллекцию генерации. Результат
     * чужой готовой генерации копируется, поэтому её удаление новую генерацию
     * не ломает. Длительность запоминается свойством медиатеки: перечитывать
     * её незачем, а списание идёт по ней же.
     */
    private function storeSourceFile(
        VideoGeneration $generation,
        VideoGenerationRequestData $request,
        ?Media $sourceMedia,
    ): void {
        if ($request->sourceFile !== null) {
            $generation->addMedia($request->sourceFile)
                ->usingFileName('source.'.($request->sourceFile->guessExtension() ?? 'bin'))
                ->withCustomProperties([VideoGeneration::DURATION_PROPERTY => $generation->duration_seconds])
                ->toMediaCollection(VideoGeneration::SOURCE_COLLECTION);

            return;
        }

        if ($sourceMedia instanceof Media) {
            $sourceMedia->copy(
                model: $generation,
                collectionName: VideoGeneration::SOURCE_COLLECTION,
                fileName: self::sourceFileName($sourceMedia),
            );
        }
    }
}

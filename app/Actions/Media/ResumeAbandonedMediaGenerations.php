<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Actions\Audio\PollAudioGeneration;
use App\Actions\Audio\RunAudioGeneration;
use App\Actions\Image\PollImageGeneration;
use App\Actions\Image\RunImageGeneration;
use App\Actions\Video\PollVideoGeneration;
use App\Actions\Video\RunVideoGeneration;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Enums\QueueName;
use App\Models\AudioGeneration;
use App\Models\ImageGeneration;
use App\Models\VideoGeneration;
use App\Support\MediaGenerationWatch;
use Carbon\CarbonInterface;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Psr\Log\LoggerInterface;

/**
 * Сторож брошенных генераций. Цепочка опроса остаётся основным ходом обработки,
 * а сторож — гарантией её непрерывности: задача очереди может погибнуть вместе
 * с воркером, и тогда генерация осталась бы подвешенной навсегда — ни задачи,
 * которая её продолжит, ни того, кто переведёт её в ошибку.
 *
 * Признак брошенности — отсутствие отметки присмотра: её ставит каждый шаг
 * обработки на срок, к которому обязан завершиться, и сам не продлевает.
 * Совсем свежая генерация брошенной не считается: между созданием записи
 * и первой отметкой проходит короткое время.
 *
 * Сторож только возвращает генерацию в обработку соответствующей задачей —
 * судьбу её решают сами задачи: постановка берёт запись под блокировкой
 * и работает только со статусом очереди, а опрос сам переводит генерацию
 * в ошибку по истечении срока удержания и отказывает генерации, запрос
 * по которой провайдеру не подтверждён.
 */
final class ResumeAbandonedMediaGenerations implements ShouldBeUnique
{
    use AsAction;

    /** Срок задачи: дольше обхода незавершённых генераций всех медиа-доменов. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 120;

    /**
     * Срок блокировки уникальности: переживает саму задачу с запасом
     * на ожидание в очереди. Секунды.
     */
    public const int JOB_UNIQUE_FOR_SECONDS = self::JOB_TIMEOUT_SECONDS + 60;

    /** Статусы незавершённой генерации: только их и разбирает сторож. */
    private const array PENDING_STATUSES = [MediaGenerationStatus::Queued, MediaGenerationStatus::Running];

    public function __construct(
        private readonly RunImageGeneration $runImageGeneration,
        private readonly PollImageGeneration $pollImageGeneration,
        private readonly RunVideoGeneration $runVideoGeneration,
        private readonly PollVideoGeneration $pollVideoGeneration,
        private readonly RunAudioGeneration $runAudioGeneration,
        private readonly PollAudioGeneration $pollAudioGeneration,
        private readonly MediaGenerationWatch $watch,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Возвращает число генераций, возвращённых в обработку.
     */
    public function handle(): int
    {
        return $this->resumeImages() + $this->resumeVideos() + $this->resumeAudio();
    }

    /**
     * Брошенные генерации изображений: в очереди уходят на выполнение заново,
     * выполняющиеся — на опрос.
     */
    private function resumeImages(): int
    {
        $resumed = 0;

        $generations = ImageGeneration::query()
            ->whereIn(column: 'status', values: self::PENDING_STATUSES)
            ->where(column: 'created_at', operator: '<=', value: $this->abandonedBefore())
            ->orderBy('id')
            ->get();

        foreach ($generations as $generation) {
            if ($this->watch->isWatched(kind: MediaGenerationKind::Image, generationId: $generation->id)) {
                continue;
            }

            if ($generation->status === MediaGenerationStatus::Queued) {
                $this->runImageGeneration->dispatchJob($generation);
            } else {
                $this->pollImageGeneration->dispatchJob($generation);
            }

            $this->report(kind: MediaGenerationKind::Image, generationId: $generation->id);
            $resumed++;
        }

        return $resumed;
    }

    /**
     * Брошенные генерации видео: дефект общий с изображениями, и разбираются
     * они теми же правилами.
     */
    private function resumeVideos(): int
    {
        $resumed = 0;

        $generations = VideoGeneration::query()
            ->whereIn(column: 'status', values: self::PENDING_STATUSES)
            ->where(column: 'created_at', operator: '<=', value: $this->abandonedBefore())
            ->orderBy('id')
            ->get();

        foreach ($generations as $generation) {
            if ($this->watch->isWatched(kind: MediaGenerationKind::Video, generationId: $generation->id)) {
                continue;
            }

            if ($generation->status === MediaGenerationStatus::Queued) {
                $this->runVideoGeneration->dispatchJob($generation);
            } else {
                $this->pollVideoGeneration->dispatchJob($generation);
            }

            $this->report(kind: MediaGenerationKind::Video, generationId: $generation->id);
            $resumed++;
        }

        return $resumed;
    }

    /**
     * Брошенные генерации аудио: дефект общий с соседними доменами,
     * и разбираются они теми же правилами.
     */
    private function resumeAudio(): int
    {
        $resumed = 0;

        $generations = AudioGeneration::query()
            ->whereIn(column: 'status', values: self::PENDING_STATUSES)
            ->where(column: 'created_at', operator: '<=', value: $this->abandonedBefore())
            ->orderBy('id')
            ->get();

        foreach ($generations as $generation) {
            if ($this->watch->isWatched(kind: MediaGenerationKind::Audio, generationId: $generation->id)) {
                continue;
            }

            if ($generation->status === MediaGenerationStatus::Queued) {
                $this->runAudioGeneration->dispatchJob($generation);
            } else {
                $this->pollAudioGeneration->dispatchJob($generation);
            }

            $this->report(kind: MediaGenerationKind::Audio, generationId: $generation->id);
            $resumed++;
        }

        return $resumed;
    }

    /**
     * Момент, раньше которого созданная генерация без отметки считается
     * брошенной: свежая ещё может не успеть её получить.
     */
    private function abandonedBefore(): CarbonInterface
    {
        return now()->subSeconds($this->config->integer('fal.watch.abandoned_after'));
    }

    /**
     * Возвращение генерации в обработку — деградация, видимая эксплуатации:
     * штатно задачи не теряются.
     */
    private function report(MediaGenerationKind $kind, int $generationId): void
    {
        $this->logger->warning(message: 'Брошенная генерация возвращена в обработку.', context: [
            'generation_id' => $generationId,
            'kind' => $kind->value,
        ]);
    }

    /**
     * Поставить обход незавершённых генераций в очередь. Работу выполняет воркер:
     * событие расписания на неё своего процесса не тратит.
     */
    public function dispatchJob(): void
    {
        self::dispatch();
    }

    /**
     * Очередь `default`: сторож работает сразу по всем медиа-доменам, поэтому
     * в доменную очередь не относится. Повторных
     * попыток нет: следующее событие расписания придёт по своим часам.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Default->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    /**
     * Предмет задачи — само действие: параметров у неё нет, поэтому
     * в очереди живёт не больше одного обхода.
     */
    public function getJobUniqueId(): string
    {
        return self::class;
    }

    public function getJobUniqueFor(): int
    {
        return self::JOB_UNIQUE_FOR_SECONDS;
    }

    public function asJob(): void
    {
        $this->handle();
    }

    public function getCommandSignature(): string
    {
        return 'media:resume-abandoned-generations';
    }

    public function getCommandDescription(): string
    {
        return 'Вернуть в обработку генерации, оставшиеся без присмотра';
    }

    public function asCommand(Command $command): int
    {
        $command->info(sprintf('Возвращено генераций: %d.', $this->handle()));

        return Command::SUCCESS;
    }
}

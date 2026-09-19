<?php

declare(strict_types=1);

namespace App\Actions\Article;

use App\Enums\QueueName;
use App\Support\ArticleAttachments;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;

/**
 * Уборка временных картинок, до сохранения записки не дошедших: брошенная форма
 * и вставленная, а потом убранная картинка иначе оставались бы в хранилище
 * навсегда. Картинки сохранённой записки живут в её медиатеке и уборки
 * не касаются.
 */
final class PruneArticleAttachments implements ShouldBeUnique
{
    use AsAction;

    /** Срок задачи: дольше обхода временного каталога. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 300;

    /**
     * Срок блокировки уникальности: переживает саму задачу с запасом
     * на ожидание в очереди. Секунды.
     */
    public const int JOB_UNIQUE_FOR_SECONDS = self::JOB_TIMEOUT_SECONDS + 60;

    public function __construct(private readonly ArticleAttachments $attachments) {}

    /**
     * Возвращает число удалённых временных картинок.
     */
    public function handle(): int
    {
        return $this->attachments->pruneOlderThan(
            now()->subHours(ArticleAttachments::RETENTION_HOURS),
        );
    }

    /**
     * Поставить уборку в очередь. Работу выполняет воркер: событие расписания
     * на обход хранилища своего процесса не тратит.
     */
    public function dispatchJob(): void
    {
        self::dispatch();
    }

    /**
     * Очередь `default`: уборка ни к одному из медиа-доменов не принадлежит.
     * Повторных попыток нет — следующее событие расписания придёт по своим часам.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Default->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    /**
     * Предмет задачи — само действие: параметров у неё нет, поэтому
     * в очереди живёт не больше одной уборки.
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
        return 'articles:prune-attachments';
    }

    public function getCommandDescription(): string
    {
        return 'Удалить временные картинки записок старше срока хранения';
    }

    public function asCommand(Command $command): int
    {
        $command->info(sprintf('Удалено временных картинок: %d.', $this->handle()));

        return Command::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\QueueName;
use App\Models\BalanceOperation;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Psr\Log\LoggerInterface;

/**
 * Удержание, не закрытое за отведённое время, закрывается автоматически
 * с полным возвратом: иначе средства зависли бы недоступными. Операция,
 * удержание под которую закрыто так, продолжения не получает: генерация,
 * дошедшая до результата позже, завершается отказом, а не списанием —
 * повторного удержания под неё никто не возьмёт.
 */
final class CloseExpiredHolds implements ShouldBeUnique
{
    use AsAction;

    /** Срок задачи: дольше обхода просроченных удержаний. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 120;

    /**
     * Срок блокировки уникальности: переживает саму задачу с запасом
     * на ожидание в очереди. Секунды.
     */
    public const int JOB_UNIQUE_FOR_SECONDS = self::JOB_TIMEOUT_SECONDS + 60;

    public function __construct(
        private readonly ReleaseHold $releaseHold,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Возвращает число закрытых удержаний.
     */
    public function handle(): int
    {
        $closed = 0;

        $expiredHolds = BalanceOperation::query()
            ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
            ->where(column: 'status', operator: '=', value: BalanceOperationStatus::Active)
            ->whereNotNull('expires_at')
            ->where(column: 'expires_at', operator: '<=', value: now())
            ->orderBy('id')
            ->get();

        foreach ($expiredHolds as $hold) {
            if (! $this->releaseHold->handle(hold: $hold, idempotencyKey: 'hold:'.$hold->id.':expired-release')) {
                continue;
            }

            $closed++;

            $this->logger->warning(message: 'Удержание закрыто автоматически по истечении срока.', context: [
                'operation_id' => $hold->id,
            ]);
        }

        return $closed;
    }

    /**
     * Поставить закрытие просроченных удержаний в очередь. Работу выполняет воркер:
     * событие расписания на неё своего процесса не тратит.
     */
    public function dispatchJob(): void
    {
        self::dispatch();
    }

    /**
     * Очередь `default`: работа денежного контура ни к одному
     * из медиа-доменов не принадлежит. Повторных
     * попыток нет: следующее событие расписания придёт по своим часам.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Default->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    /**
     * Предмет задачи — само действие: параметров у неё нет, поэтому
     * в очереди живёт не больше одного закрытия.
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
        return 'billing:close-expired-holds';
    }

    public function getCommandDescription(): string
    {
        return 'Закрыть удержания с истёкшим сроком с полным возвратом';
    }

    public function asCommand(Command $command): int
    {
        $command->info(sprintf('Закрыто удержаний: %d.', $this->handle()));

        return Command::SUCCESS;
    }
}

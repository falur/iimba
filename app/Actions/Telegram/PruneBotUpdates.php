<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Data\Telegram\BotPruningResultData;
use App\Enums\QueueName;
use App\Models\TelegramLinkToken;
use App\Models\TelegramUpdate;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;

/**
 * Уборка следов телеграм-бота: разобранных обновлений старше срока хранения
 * и просроченных кодов подключения. Без неё обе таблицы росли бы без предела —
 * обновления приходят каждым кругом опроса.
 *
 * Неразобранное обновление не удаляется никогда: оно означает незавершённую
 * работу, и следующий круг опроса обязан её увидеть.
 */
final class PruneBotUpdates implements ShouldBeUnique
{
    use AsAction;

    /**
     * Срок хранения разобранных обновлений. Telegram держит их у себя
     * не дольше суток, поэтому недели хватает с большим запасом на разбор
     * происшествий. Дни.
     */
    public const int RETENTION_DAYS = 7;

    /**
     * Срок задачи: дольше двух удаляющих запросов и короче возврата задачи
     * очередью — иначе над одной уборкой окажутся две задачи сразу. Согласие
     * этих сроков проверяет `App\Actions\System\VerifyConfiguration`. Секунды.
     */
    public const int JOB_TIMEOUT_SECONDS = 240;

    /**
     * Срок блокировки уникальности: переживает саму задачу с запасом
     * на ожидание в очереди. Секунды.
     */
    public const int JOB_UNIQUE_FOR_SECONDS = self::JOB_TIMEOUT_SECONDS + 60;

    /**
     * Обе таблицы чистятся одним запросом каждая: перебор записей по одной
     * означал бы запросы в цикле. Число удалённых строк отдаёт построитель
     * запросов — у Eloquent его тип не выражен.
     */
    public function handle(): BotPruningResultData
    {
        return new BotPruningResultData(
            updates: TelegramUpdate::query()
                ->whereNotNull('processed_at')
                ->where(column: 'received_at', operator: '<', value: now()->subDays(self::RETENTION_DAYS))
                ->toBase()
                ->delete(),
            linkTokens: TelegramLinkToken::query()
                ->where(column: 'expires_at', operator: '<', value: now())
                ->toBase()
                ->delete(),
        );
    }

    /**
     * Поставить уборку в очередь. Работу выполняет воркер: событие расписания
     * на обход таблиц своего процесса не тратит.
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
        return 'telegram:prune-updates';
    }

    public function getCommandDescription(): string
    {
        return 'Удалить разобранные обновления бота старше срока хранения и просроченные коды подключения';
    }

    public function asCommand(Command $command): int
    {
        $pruned = $this->handle();

        $command->info(sprintf(
            'Удалено обновлений бота: %d, просроченных кодов подключения: %d.',
            $pruned->updates,
            $pruned->linkTokens,
        ));

        return Command::SUCCESS;
    }
}

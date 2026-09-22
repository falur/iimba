<?php

declare(strict_types=1);

namespace App\Actions\System;

use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Billing\ReconcileMediaCharges;
use App\Actions\Billing\ReconcilePendingPayments;
use App\Actions\Chat\SyncChatModels;
use App\Actions\Image\PollImageGeneration;
use App\Actions\Image\RunImageGeneration;
use App\Actions\Image\SyncImageModels;
use App\Actions\Media\ResumeAbandonedMediaGenerations;
use App\Actions\Telegram\PruneBotUpdates;
use App\Actions\Telegram\SendBotMessage;
use App\Actions\Video\PollVideoGeneration;
use App\Actions\Video\RunVideoGeneration;
use App\Actions\Video\SyncVideoModels;
use App\Data\System\ConfigurationIssueData;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Проверка согласованности настроек окружения. Отдельные значения по одному
 * верны почти всегда, а вредит их сочетание: очередь, возвращающая задачу
 * в работу раньше, чем та умрёт, порождает вторую задачу над той же
 * генерацией, а задача, живущая меньше суммы своих запросов, гибнет
 * на скачивании результата.
 *
 * Проверка нужна именно на рабочем сервере: значения приходят из `.env`,
 * и тест, идущий на настройках тестового окружения, о них ничего не знает.
 * Выкат запускает её после применения новой версии.
 */
final class VerifyConfiguration
{
    use AsAction;

    /** Сроки всех задач очереди: и медийной цепочки, и расписания. Секунды. */
    private const array QUEUE_JOB_TIMEOUTS = [
        RunImageGeneration::JOB_TIMEOUT_SECONDS,
        PollImageGeneration::JOB_TIMEOUT_SECONDS,
        RunVideoGeneration::JOB_TIMEOUT_SECONDS,
        PollVideoGeneration::JOB_TIMEOUT_SECONDS,
        SyncChatModels::JOB_TIMEOUT_SECONDS,
        SyncImageModels::JOB_TIMEOUT_SECONDS,
        SyncVideoModels::JOB_TIMEOUT_SECONDS,
        ResumeAbandonedMediaGenerations::JOB_TIMEOUT_SECONDS,
        CloseExpiredHolds::JOB_TIMEOUT_SECONDS,
        ReconcileMediaCharges::JOB_TIMEOUT_SECONDS,
        ReconcilePendingPayments::JOB_TIMEOUT_SECONDS,
        SendBotMessage::JOB_TIMEOUT_SECONDS,
        PruneBotUpdates::JOB_TIMEOUT_SECONDS,
    ];

    public function __construct(private readonly Config $config) {}

    /**
     * Найденные расхождения; пустой список — настройки согласованы.
     *
     * @return array<int, ConfigurationIssueData>
     */
    public function handle(): array
    {
        $issues = [
            $this->queueOutlivesJobs(),
            $this->queueOutlivesWorker(),
            $this->pollOutlivesRequests(chain: 'изображений', jobTimeout: PollImageGeneration::JOB_TIMEOUT_SECONDS),
            $this->pollOutlivesRequests(chain: 'видео', jobTimeout: PollVideoGeneration::JOB_TIMEOUT_SECONDS),
            $this->runOutlivesSubmit(chain: 'изображений', jobTimeout: RunImageGeneration::JOB_TIMEOUT_SECONDS),
            $this->runOutlivesSubmit(chain: 'видео', jobTimeout: RunVideoGeneration::JOB_TIMEOUT_SECONDS),
            $this->stockWaitFitsRequest(),
            $this->botMessageOutlivesRequest(),
            ...$this->uniqueLocksOutliveJobs(),
        ];

        return array_values(array_filter(
            array: $issues,
            callback: static fn (?ConfigurationIssueData $issue): bool => $issue instanceof ConfigurationIssueData,
        ));
    }

    /**
     * Очередь обязана возвращать задачу в работу позже, чем задача умирает:
     * иначе над одним предметом окажутся две задачи сразу. Сравнивается
     * самая долгая задача очереди, а не только медийная: расписание ставит
     * в ту же очередь свои.
     */
    private function queueOutlivesJobs(): ?ConfigurationIssueData
    {
        $retryAfter = $this->queueRetryAfter();
        $longestJob = max(self::QUEUE_JOB_TIMEOUTS);

        if ($retryAfter === null || $retryAfter > $longestJob) {
            return null;
        }

        return new ConfigurationIssueData(
            setting: $this->retryAfterSetting(),
            problem: sprintf(
                'Очередь возвращает задачу в работу через %d с, а самая долгая задача живёт %d с: над одним предметом окажутся две задачи.',
                $retryAfter,
                $longestJob,
            ),
        );
    }

    /**
     * То же и для срока воркера: задача без собственного срока живёт именно
     * столько.
     */
    private function queueOutlivesWorker(): ?ConfigurationIssueData
    {
        $retryAfter = $this->queueRetryAfter();
        $workerTimeout = $this->workerTimeout();

        if ($retryAfter === null || $workerTimeout === 0 || $retryAfter > $workerTimeout) {
            return null;
        }

        return new ConfigurationIssueData(
            setting: $this->retryAfterSetting(),
            problem: sprintf(
                'Очередь возвращает задачу в работу через %d с, а воркер убивает её через %d с: задача без собственного срока будет доставлена дважды.',
                $retryAfter,
                $workerTimeout,
            ),
        );
    }

    /**
     * Задача опроса обязана жить дольше суммы своих запросов к провайдеру:
     * статуса, результата и скачивания файла.
     */
    private function pollOutlivesRequests(string $chain, int $jobTimeout): ?ConfigurationIssueData
    {
        $requests = $this->config->integer('fal.timeouts.status') * 2
            + $this->config->integer('fal.timeouts.download');

        if ($jobTimeout > $requests) {
            return null;
        }

        return new ConfigurationIssueData(
            setting: 'fal.timeouts.download',
            problem: sprintf(
                'Задача опроса %s живёт %d с, а её запросы к провайдеру занимают до %d с: задачу убьёт на скачивании результата.',
                $chain,
                $jobTimeout,
                $requests,
            ),
        );
    }

    /**
     * Задача запуска обязана жить дольше постановки запроса в очередь
     * провайдера: умерев на ней, она оставит генерацию без идентификатора
     * запроса.
     */
    private function runOutlivesSubmit(string $chain, int $jobTimeout): ?ConfigurationIssueData
    {
        $submit = $this->config->integer('fal.timeouts.submit');

        if ($jobTimeout > $submit) {
            return null;
        }

        return new ConfigurationIssueData(
            setting: 'fal.timeouts.submit',
            problem: sprintf(
                'Задача запуска %s живёт %d с, а постановка запроса провайдеру занимает до %d с: генерация останется без подтверждённого запроса.',
                $chain,
                $jobTimeout,
                $submit,
            ),
        );
    }

    /**
     * Ожидание места в окне частоты стока вместе с обращениями к нему обязано
     * укладываться в предел времени выполнения запроса: и поиск, и добавление
     * картинки идут прямо в запросе пользователя, а обработчиков PHP
     * на рабочем сервере восемь — ждущий дольше положенного запрос занимает
     * один из них до самого разрыва соединения.
     */
    private function stockWaitFitsRequest(): ?ConfigurationIssueData
    {
        $limit = $this->config->integer('pixabay.request_time_limit');

        if ($limit === 0) {
            return null;
        }

        $wait = $this->config->integer('pixabay.rate.wait_budget');
        $requests = $this->config->integer('pixabay.timeouts.search')
            + $this->config->integer('pixabay.timeouts.download');

        if ($wait + $requests < $limit) {
            return null;
        }

        return new ConfigurationIssueData(
            setting: 'pixabay.rate.wait_budget',
            problem: sprintf(
                'Запрос к стоку ждёт места в окне до %d с и обращается к Pixabay до %d с, а предел времени выполнения запроса — %d с: обработчик PHP будет занят до разрыва соединения.',
                $wait,
                $requests,
                $limit,
            ),
        );
    }

    /**
     * Задача сообщения бота обязана жить дольше своего запроса к Telegram:
     * умерев на нём, она не узнает исхода отправки — а исход решает и судьбу
     * подключения, и нужен ли повтор.
     */
    private function botMessageOutlivesRequest(): ?ConfigurationIssueData
    {
        $request = $this->config->integer('telegram.timeout');

        if ($request < SendBotMessage::JOB_TIMEOUT_SECONDS) {
            return null;
        }

        return new ConfigurationIssueData(
            setting: 'telegram.timeout',
            problem: sprintf(
                'Задача сообщения бота живёт %d с, а запрос к Telegram занимает до %d с: задачу убьёт на отправке.',
                SendBotMessage::JOB_TIMEOUT_SECONDS,
                $request,
            ),
        );
    }

    /**
     * Блокировка уникальности каждой задачи расписания обязана переживать
     * саму задачу: отпущенная раньше срока, она пустила бы в очередь вторую
     * задачу над тем же предметом — ровно то, от чего уникальность и заводилась.
     *
     * @return array<int, ConfigurationIssueData|null>
     */
    private function uniqueLocksOutliveJobs(): array
    {
        return [
            $this->uniqueLockOutlivesJob(
                job: 'синхронизации каталога чат-моделей',
                setting: 'App\\Actions\\Chat\\SyncChatModels::JOB_UNIQUE_FOR_SECONDS',
                jobTimeout: SyncChatModels::JOB_TIMEOUT_SECONDS,
                uniqueFor: SyncChatModels::JOB_UNIQUE_FOR_SECONDS,
            ),
            $this->uniqueLockOutlivesJob(
                job: 'синхронизации каталога моделей изображений',
                setting: 'App\\Actions\\Image\\SyncImageModels::JOB_UNIQUE_FOR_SECONDS',
                jobTimeout: SyncImageModels::JOB_TIMEOUT_SECONDS,
                uniqueFor: SyncImageModels::JOB_UNIQUE_FOR_SECONDS,
            ),
            $this->uniqueLockOutlivesJob(
                job: 'синхронизации каталога моделей видео',
                setting: 'App\\Actions\\Video\\SyncVideoModels::JOB_UNIQUE_FOR_SECONDS',
                jobTimeout: SyncVideoModels::JOB_TIMEOUT_SECONDS,
                uniqueFor: SyncVideoModels::JOB_UNIQUE_FOR_SECONDS,
            ),
            $this->uniqueLockOutlivesJob(
                job: 'сторожа брошенных генераций',
                setting: 'App\\Actions\\Media\\ResumeAbandonedMediaGenerations::JOB_UNIQUE_FOR_SECONDS',
                jobTimeout: ResumeAbandonedMediaGenerations::JOB_TIMEOUT_SECONDS,
                uniqueFor: ResumeAbandonedMediaGenerations::JOB_UNIQUE_FOR_SECONDS,
            ),
            $this->uniqueLockOutlivesJob(
                job: 'закрытия просроченных удержаний',
                setting: 'App\\Actions\\Billing\\CloseExpiredHolds::JOB_UNIQUE_FOR_SECONDS',
                jobTimeout: CloseExpiredHolds::JOB_TIMEOUT_SECONDS,
                uniqueFor: CloseExpiredHolds::JOB_UNIQUE_FOR_SECONDS,
            ),
            $this->uniqueLockOutlivesJob(
                job: 'суточной сверки списаний',
                setting: 'App\\Actions\\Billing\\ReconcileMediaCharges::JOB_UNIQUE_FOR_SECONDS',
                jobTimeout: ReconcileMediaCharges::JOB_TIMEOUT_SECONDS,
                uniqueFor: ReconcileMediaCharges::JOB_UNIQUE_FOR_SECONDS,
            ),
            $this->uniqueLockOutlivesJob(
                job: 'досверки платежей без подтверждения',
                setting: 'App\\Actions\\Billing\\ReconcilePendingPayments::JOB_UNIQUE_FOR_SECONDS',
                jobTimeout: ReconcilePendingPayments::JOB_TIMEOUT_SECONDS,
                uniqueFor: ReconcilePendingPayments::JOB_UNIQUE_FOR_SECONDS,
            ),
            $this->uniqueLockOutlivesJob(
                job: 'уборки обновлений телеграм-бота',
                setting: 'App\\Actions\\Telegram\\PruneBotUpdates::JOB_UNIQUE_FOR_SECONDS',
                jobTimeout: PruneBotUpdates::JOB_TIMEOUT_SECONDS,
                uniqueFor: PruneBotUpdates::JOB_UNIQUE_FOR_SECONDS,
            ),
        ];
    }

    /**
     * Срок блокировки уникальности одной задачи против срока самой задачи.
     */
    private function uniqueLockOutlivesJob(string $job, string $setting, int $jobTimeout, int $uniqueFor): ?ConfigurationIssueData
    {
        if ($uniqueFor > $jobTimeout) {
            return null;
        }

        return new ConfigurationIssueData(
            setting: $setting,
            problem: sprintf(
                'Блокировка уникальности %s держится %d с, а сама задача живёт %d с: в очередь попадёт её дубликат.',
                $job,
                $uniqueFor,
                $jobTimeout,
            ),
        );
    }

    /**
     * Через сколько секунд очередь по умолчанию возвращает незавершённую
     * задачу в работу. `null` — у соединения такого срока нет: синхронная
     * очередь задачу не теряет.
     */
    private function queueRetryAfter(): ?int
    {
        $retryAfter = $this->config->get($this->retryAfterSetting());

        return is_int($retryAfter) ? $retryAfter : null;
    }

    private function retryAfterSetting(): string
    {
        return 'queue.connections.'.$this->config->string('queue.default').'.retry_after';
    }

    /**
     * Самый долгий срок воркера среди супервизоров Horizon. Ноль — сроков
     * не задано.
     */
    private function workerTimeout(): int
    {
        $timeout = 0;

        foreach ($this->config->array('horizon.defaults') as $supervisor) {
            if (! is_array($supervisor) || ! is_int($supervisor['timeout'] ?? null)) {
                continue;
            }

            $timeout = max($timeout, $supervisor['timeout']);
        }

        return $timeout;
    }

    public function getCommandSignature(): string
    {
        return 'config:verify';
    }

    public function getCommandDescription(): string
    {
        return 'Проверить согласованность настроек окружения между собой';
    }

    public function asCommand(Command $command): int
    {
        $issues = $this->handle();

        if ($issues === []) {
            $command->info('Настройки согласованы.');

            return Command::SUCCESS;
        }

        foreach ($issues as $issue) {
            $command->error(sprintf('%s — %s', $issue->setting, $issue->problem));
        }

        return Command::FAILURE;
    }
}

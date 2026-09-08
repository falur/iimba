<?php

declare(strict_types=1);

namespace App\Actions\System;

use App\Actions\Image\PollImageGeneration;
use App\Actions\Image\RunImageGeneration;
use App\Actions\Video\PollVideoGeneration;
use App\Actions\Video\RunVideoGeneration;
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

    /** Сроки задач очереди, работающих с провайдером медиа. Секунды. */
    private const array MEDIA_JOB_TIMEOUTS = [
        RunImageGeneration::JOB_TIMEOUT_SECONDS,
        PollImageGeneration::JOB_TIMEOUT_SECONDS,
        RunVideoGeneration::JOB_TIMEOUT_SECONDS,
        PollVideoGeneration::JOB_TIMEOUT_SECONDS,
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
        ];

        return array_values(array_filter(
            array: $issues,
            callback: static fn (?ConfigurationIssueData $issue): bool => $issue instanceof ConfigurationIssueData,
        ));
    }

    /**
     * Очередь обязана возвращать задачу в работу позже, чем задача умирает:
     * иначе над одной генерацией окажутся две задачи сразу.
     */
    private function queueOutlivesJobs(): ?ConfigurationIssueData
    {
        $retryAfter = $this->queueRetryAfter();
        $longestJob = max(self::MEDIA_JOB_TIMEOUTS);

        if ($retryAfter === null || $retryAfter > $longestJob) {
            return null;
        }

        return new ConfigurationIssueData(
            setting: $this->retryAfterSetting(),
            problem: sprintf(
                'Очередь возвращает задачу в работу через %d с, а самая долгая задача живёт %d с: над одной генерацией окажутся две задачи.',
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

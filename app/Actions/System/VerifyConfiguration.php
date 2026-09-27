<?php

declare(strict_types=1);

namespace App\Actions\System;

use App\Actions\Audio\PollAudioGeneration;
use App\Actions\Audio\RunAudioGeneration;
use App\Actions\Image\PollImageGeneration;
use App\Actions\Image\RunImageGeneration;
use App\Actions\Telegram\SendBotMessage;
use App\Actions\Video\PollVideoGeneration;
use App\Actions\Video\RunVideoGeneration;
use App\Data\System\ConfigurationIssueData;
use App\Data\System\QueueJobTimingData;
use App\Support\QueueJobTimings;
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

    public function __construct(
        private readonly Config $config,
        private readonly QueueJobTimings $queueJobTimings,
    ) {}

    /**
     * Найденные расхождения; пустой список — настройки согласованы.
     *
     * @return array<int, ConfigurationIssueData>
     */
    public function handle(): array
    {
        $jobs = $this->queueJobTimings->all();

        $issues = [
            $this->seoOrigin(),
            $this->queueOutlivesJobs($jobs),
            $this->queueOutlivesWorker(),
            $this->pollOutlivesRequests(chain: 'изображений', jobTimeout: PollImageGeneration::JOB_TIMEOUT_SECONDS),
            $this->pollOutlivesRequests(chain: 'видео', jobTimeout: PollVideoGeneration::JOB_TIMEOUT_SECONDS),
            $this->pollOutlivesRequests(chain: 'аудио', jobTimeout: PollAudioGeneration::JOB_TIMEOUT_SECONDS),
            $this->runOutlivesSubmit(chain: 'изображений', jobTimeout: RunImageGeneration::JOB_TIMEOUT_SECONDS),
            $this->runOutlivesSubmit(chain: 'видео', jobTimeout: RunVideoGeneration::JOB_TIMEOUT_SECONDS),
            $this->runOutlivesPreparation(),
            $this->runOutlivesSourceFileUpload(),
            $this->stockWaitFitsRequest(),
            $this->botMessageOutlivesRequest(),
            ...$this->uniqueLocksOutliveJobs($jobs),
            ...$this->jobsDeclareTheirTimings($jobs),
        ];

        return array_values(array_filter(
            array: $issues,
            callback: static fn (?ConfigurationIssueData $issue): bool => $issue instanceof ConfigurationIssueData,
        ));
    }

    private function seoOrigin(): ?ConfigurationIssueData
    {
        $origin = $this->config->get('app.url');
        $parts = is_string($origin) ? parse_url($origin) : false;
        $valid = is_array($parts)
            && in_array(needle: $parts['scheme'] ?? null, haystack: ['http', 'https'], strict: true)
            && is_string($parts['host'] ?? null)
            && $parts['host'] !== ''
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && ! isset($parts['path'])
            && ! isset($parts['query'])
            && ! isset($parts['fragment']);

        if (! $valid) {
            return new ConfigurationIssueData(
                setting: 'APP_URL',
                problem: 'Основной адрес должен быть абсолютным HTTP(S) origin без пути, query и учётных данных.',
            );
        }

        if (! $this->config->boolean('seo.indexing_enabled')) {
            return null;
        }

        if ($this->config->get('app.env') !== 'production'
            || $parts['scheme'] !== 'https'
            || isset($parts['port'])) {
            return new ConfigurationIssueData(
                setting: 'SEO_INDEXING_ENABLED',
                problem: 'Индексация разрешена только в production с APP_URL на HTTPS и без нестандартного порта.',
            );
        }

        return null;
    }

    /**
     * Очередь обязана возвращать задачу в работу позже, чем задача умирает:
     * иначе над одним предметом окажутся две задачи сразу. Сравнивается
     * самая долгая задача очереди, а не только медийная: расписание ставит
     * в ту же очередь свои.
     *
     * @param  array<int, QueueJobTimingData>  $jobs
     */
    private function queueOutlivesJobs(array $jobs): ?ConfigurationIssueData
    {
        $retryAfter = $this->queueRetryAfter();
        $longest = $this->longestJob($jobs);

        if ($retryAfter === null || ! $longest instanceof QueueJobTimingData || $longest->timeoutSeconds === null) {
            return null;
        }

        if ($retryAfter > $longest->timeoutSeconds) {
            return null;
        }

        return new ConfigurationIssueData(
            setting: $this->retryAfterSetting(),
            problem: sprintf(
                'Очередь возвращает задачу в работу через %d с, а самая долгая задача %s живёт %d с: над одним предметом окажутся две задачи.',
                $retryAfter,
                $longest->actionClass,
                $longest->timeoutSeconds,
            ),
        );
    }

    /**
     * Самая долгая задача приложения из тех, чей срок объявлен.
     *
     * @param  array<int, QueueJobTimingData>  $jobs
     */
    private function longestJob(array $jobs): ?QueueJobTimingData
    {
        $longest = null;

        foreach ($jobs as $job) {
            if ($job->timeoutSeconds === null) {
                continue;
            }

            if (! $longest instanceof QueueJobTimingData || $job->timeoutSeconds > ($longest->timeoutSeconds ?? 0)) {
                $longest = $job;
            }
        }

        return $longest;
    }

    /**
     * Задача, сроков которой проверке не видно, — дыра в самой проверке:
     * промолчав о ней, проверка сказала бы «настройки согласованы» о том,
     * чего не сверяла. Поэтому необъявленный срок называется расхождением
     * наравне с нарушенным.
     *
     * @param  array<int, QueueJobTimingData>  $jobs
     * @return array<int, ConfigurationIssueData>
     */
    private function jobsDeclareTheirTimings(array $jobs): array
    {
        $issues = [];

        foreach ($jobs as $job) {
            if ($job->timeoutSeconds === null) {
                $issues[] = new ConfigurationIssueData(
                    setting: $job->actionClass.'::'.QueueJobTimings::TIMEOUT_CONSTANT,
                    problem: 'Срок задачи константой не объявлен: сверить его со сроком возврата задачи очередью нечем.',
                );
            }

            if ($job->isUnique && $job->uniqueForSeconds === null) {
                $issues[] = new ConfigurationIssueData(
                    setting: $job->actionClass.'::'.QueueJobTimings::UNIQUE_FOR_CONSTANT,
                    problem: 'Срок блокировки уникальности константой не объявлен: сверить его со сроком самой задачи нечем.',
                );
            }
        }

        return $issues;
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
     * статуса, результата и скачивания результата. Число файлов результата
     * в сумму не входит: результат из нескольких файлов делит один срок
     * скачивания на все свои файлы.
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
     * Задача запуска аудио обязана жить дольше обеих своих ступеней: у части
     * моделей озвучки она сначала ставит подготовительную ступень, ждёт её
     * готовности и только потом ставит основной запрос. Умерев на ожидании,
     * она оставила бы генерацию без подтверждённого запроса — и сторож
     * поставил бы её заново, оплатив подготовку дважды.
     */
    private function runOutlivesPreparation(): ?ConfigurationIssueData
    {
        $requests = $this->config->integer('fal.timeouts.submit') * 2
            + $this->config->integer('fal.preparation.timeout')
            + $this->config->integer('fal.timeouts.status');

        if ($requests < RunAudioGeneration::JOB_TIMEOUT_SECONDS) {
            return null;
        }

        return new ConfigurationIssueData(
            setting: 'fal.preparation.timeout',
            problem: sprintf(
                'Задача запуска аудио живёт %d с, а обе ступени её запроса занимают до %d с: генерация останется без подтверждённого запроса.',
                RunAudioGeneration::JOB_TIMEOUT_SECONDS,
                $requests,
            ),
        );
    }

    /**
     * Задача запуска аудио обязана жить дольше загрузки исходного файла
     * в хранилище провайдера: часть моделей принимает файл только ссылкой,
     * и перед постановкой запроса задача кладёт файл туда двумя обращениями.
     * Умерев на загрузке, она оставила бы генерацию без подтверждённого
     * запроса.
     */
    private function runOutlivesSourceFileUpload(): ?ConfigurationIssueData
    {
        $requests = $this->config->integer('fal.timeouts.submit') * 2
            + $this->config->integer('fal.timeouts.upload');

        if ($requests < RunAudioGeneration::JOB_TIMEOUT_SECONDS) {
            return null;
        }

        return new ConfigurationIssueData(
            setting: 'fal.timeouts.upload',
            problem: sprintf(
                'Задача запуска аудио живёт %d с, а загрузка исходного файла вместе с постановкой запроса занимает до %d с: генерация останется без подтверждённого запроса.',
                RunAudioGeneration::JOB_TIMEOUT_SECONDS,
                $requests,
            ),
        );
    }

    /**
     * Ожидание места в окне частоты стока вместе с обращениями к нему обязано
     * укладываться в предел времени выполнения запроса пользователя.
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
     * Задача сообщения бота обязана жить дольше своего запроса к Telegram.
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
     * Перечень задач берётся из каталога действий, а не набирается руками:
     * набранный руками, он пропустил бы следующую добавленную задачу молча.
     *
     * @param  array<int, QueueJobTimingData>  $jobs
     * @return array<int, ConfigurationIssueData>
     */
    private function uniqueLocksOutliveJobs(array $jobs): array
    {
        $issues = [];

        foreach ($jobs as $job) {
            if (! $job->isUnique || $job->uniqueForSeconds === null || $job->timeoutSeconds === null) {
                continue;
            }

            if ($job->uniqueForSeconds > $job->timeoutSeconds) {
                continue;
            }

            $issues[] = new ConfigurationIssueData(
                setting: $job->actionClass.'::'.QueueJobTimings::UNIQUE_FOR_CONSTANT,
                problem: sprintf(
                    'Блокировка уникальности задачи держится %d с, а сама задача живёт %d с: в очередь попадёт её дубликат.',
                    $job->uniqueForSeconds,
                    $job->timeoutSeconds,
                ),
            );
        }

        return $issues;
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

<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\ChargeReconciliationResultData;
use App\Data\Provider\MediaBillingEventData;
use App\Enums\QueueName;
use App\Integrations\Contracts\MediaProvider;
use App\Models\AudioGeneration;
use App\Models\ImageGeneration;
use App\Models\VideoGeneration;
use App\Support\MediaPricing;
use Carbon\CarbonImmutable;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Psr\Log\LoggerInterface;

/**
 * Суточная сверка списаний за генерации медиа с фактическим счётом провайдера.
 * Списывать по факту сразу нельзя: счёт появляется у провайдера позже
 * завершения запроса, поэтому сверка идёт с лагом и уточняет уже сделанное
 * списание — недостачу дописывает, переплату возвращает.
 *
 * Сверка одна на все домены fal: счёт провайдера не различает, чем была
 * генерация, и делить обход по доменам значило бы дважды ходить за одним и тем
 * же ответом. Кандидаты собираются из генераций изображений, видео и аудио,
 * счёт запрашивается одним проходом за общий период, а уточняются списания
 * по одним и тем же правилам.
 *
 * Счёт запрашивается за период целиком, а не по каждому запросу отдельно:
 * провайдер ограничивает частоту обращений, и поштучный запрос упирался бы
 * в неё на первой же полусотне генераций.
 */
final class ReconcileMediaCharges implements ShouldBeUnique
{
    use AsAction;

    /** Срок задачи: дольше запроса счёта у провайдера и следующего
     * за ним обхода кандидатов. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 240;

    /**
     * Срок блокировки уникальности: переживает саму задачу с запасом
     * на ожидание в очереди. Секунды.
     */
    public const int JOB_UNIQUE_FOR_SECONDS = self::JOB_TIMEOUT_SECONDS + 60;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly ReconcileCharge $reconcileCharge,
        private readonly ConnectionInterface $connection,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(): ChargeReconciliationResultData
    {
        $candidates = $this->candidates();
        $earliest = $candidates[0] ?? null;

        if ($earliest === null) {
            return ChargeReconciliationResultData::completed(
                reconciledCount: 0,
                differenceCount: 0,
                refinedCount: 0,
                differenceAmount: 0,
            );
        }

        $billing = $this->mediaProvider->billingEvents(
            start: $this->periodStart($earliest->finished_at),
            end: now(),
        );

        if (! $billing->isAvailable) {
            return ChargeReconciliationResultData::providerUnavailable();
        }

        return $this->applyTo(candidates: $candidates, costs: $this->costsByRequestId($billing->events));
    }

    /**
     * Генерации всех доменов, ждущие сверки, свежие снизу: счёт запрашивается
     * от самой ранней из них, поэтому порядок общий, а не по домену.
     *
     * @return array<int, AudioGeneration|ImageGeneration|VideoGeneration>
     */
    private function candidates(): array
    {
        $candidates = array_merge(
            $this->awaitingReconciliation(ImageGeneration::query()->withTrashed())->get()->all(),
            $this->awaitingReconciliation(VideoGeneration::query()->withTrashed())->get()->all(),
            $this->awaitingReconciliation(AudioGeneration::query()->withTrashed())->get()->all(),
        );

        usort(
            array: $candidates,
            callback: static fn (
                AudioGeneration|ImageGeneration|VideoGeneration $first,
                AudioGeneration|ImageGeneration|VideoGeneration $second,
            ): int => ($first->finished_at?->getTimestamp() ?? 0) <=> ($second->finished_at?->getTimestamp() ?? 0),
        );

        return $candidates;
    }

    /**
     * Отбор генераций, ждущих сверки: провайдер выдал по ним идентификатор
     * запроса, сверки ещё не было, а завершились они не позже лага и не раньше
     * предельного возраста. Мягко удалённые пользователем входят наравне
     * с остальными: списание за них сохраняется, значит и уточняться оно должно.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function awaitingReconciliation(Builder $query): Builder
    {
        return $query
            ->whereNotNull('provider_request_id')
            ->whereNull('reconciled_at')
            ->whereNotNull('finished_at')
            ->where(column: 'finished_at', operator: '<=', value: now()->subHours($this->config->integer('billing.reconcile_lag_hours')))
            ->where(column: 'finished_at', operator: '>=', value: now()->subDays($this->config->integer('billing.reconcile_max_age_days')));
    }

    /**
     * Начало периода счёта. Событие датировано временем запроса у провайдера,
     * а наш `finished_at` ставится после выполнения, опроса статуса и скачивания
     * результата: разойтись они могут на всё время генерации, а дольше срока
     * удержания она не живёт. Выборка кандидатов завершённых генераций пустой
     * даты не даёт; подстановка предельного возраста период только расширяет.
     */
    private function periodStart(?CarbonImmutable $earliestFinishedAt): CarbonImmutable
    {
        $finishedAt = $earliestFinishedAt
            ?? now()->subDays($this->config->integer('billing.reconcile_max_age_days'));

        return $finishedAt->subMinutes($this->config->integer('billing.media_hold_lifetime_minutes'));
    }

    /**
     * Стоимость по каждому запросу провайдера в тысячных долях копейки.
     * Несколько событий одного запроса складываются: провайдер выставляет
     * счёт по частям, а платим мы за запрос целиком.
     *
     * @param  array<int, MediaBillingEventData>  $events
     * @return array<string, int>
     */
    private function costsByRequestId(array $events): array
    {
        $costs = [];

        foreach ($events as $event) {
            $costs[$event->requestId] = ($costs[$event->requestId] ?? 0) + $event->costThousandths;
        }

        return $costs;
    }

    /**
     * Сверка кандидатов со счётом провайдера. Генерация, счёта по которой нет,
     * остаётся несверенной и попадает в следующий прогон, пока не выйдет
     * за предельный возраст.
     *
     * @param  array<int, AudioGeneration|ImageGeneration|VideoGeneration>  $candidates
     * @param  array<string, int>  $costs
     */
    private function applyTo(array $candidates, array $costs): ChargeReconciliationResultData
    {
        $reconciledCount = 0;
        $differenceCount = 0;
        $refinedCount = 0;
        $differenceAmount = 0;

        foreach ($candidates as $generation) {
            $costThousandths = $this->costOf(
                requestIds: $generation->reconciliationRequestIds(),
                costs: $costs,
            );

            if ($costThousandths === null) {
                continue;
            }

            $providerActualCost = MediaPricing::providerCost($costThousandths);
            $difference = $this->differenceOf(generation: $generation, providerActualCost: $providerActualCost);

            $reconciledCount++;

            if ($difference !== 0) {
                $differenceCount++;
                $differenceAmount += abs($difference);
            }

            if ($this->reconcile(generation: $generation, providerActualCost: $providerActualCost, difference: $difference)) {
                $refinedCount++;
            }
        }

        $this->warnAboutDifferences(
            reconciledCount: $reconciledCount,
            differenceCount: $differenceCount,
            refinedCount: $refinedCount,
            differenceAmount: $differenceAmount,
        );

        return ChargeReconciliationResultData::completed(
            reconciledCount: $reconciledCount,
            differenceCount: $differenceCount,
            refinedCount: $refinedCount,
            differenceAmount: $differenceAmount,
        );
    }

    /**
     * Фактическая себестоимость генерации в тысячных долях копейки: сумма
     * счетов по всем её обращениям к провайдеру. У двухступенчатой озвучки
     * их два, и учитывать нужно оба — пользователь заплатил за обе ступени.
     *
     * Недостающий счёт хотя бы по одному обращению оставляет генерацию
     * несверенной: уточнить списание по половине счёта значило бы вернуть
     * пользователю деньги, которые провайдеру уже заплачены.
     *
     * @param  array<int, string>  $requestIds
     * @param  array<string, int>  $costs
     */
    private function costOf(array $requestIds, array $costs): ?int
    {
        if ($requestIds === []) {
            return null;
        }

        $total = 0;

        foreach ($requestIds as $requestId) {
            $cost = $costs[$requestId] ?? null;

            if ($cost === null) {
                return null;
            }

            $total += $cost;
        }

        return $total;
    }

    /**
     * Расхождение нашего списания с фактическим счётом. Генерация без списания —
     * ошибка, отмена или истёкшее удержание — расхождения не даёт: платить
     * за неё пользователь и не должен был.
     */
    private function differenceOf(AudioGeneration|ImageGeneration|VideoGeneration $generation, int $providerActualCost): int
    {
        if ($generation->charged_amount === null) {
            return 0;
        }

        return MediaPricing::reconciliationDifference(
            providerActualCost: $providerActualCost,
            markupPercent: $generation->markup_percent,
            chargedAmount: $generation->charged_amount,
        );
    }

    /**
     * Фактическая себестоимость и отметка сверки сохраняются одной транзакцией
     * с уточнением: помеченная сверенной генерация в выборку больше не попадёт,
     * поэтому порознь эти записи расходились бы навсегда. Запись читается
     * заново без глобальных ограничений: мягко удалённая пользователем
     * генерация сверяется наравне с остальными. Возвращает `true`,
     * если уточнение проведено.
     */
    private function reconcile(
        AudioGeneration|ImageGeneration|VideoGeneration $generation,
        int $providerActualCost,
        int $difference,
    ): bool {
        $threshold = $this->config->integer('billing.reconcile_threshold_kopecks');

        return $this->connection->transaction(function () use ($generation, $providerActualCost, $difference, $threshold): bool {
            $locked = $generation->newQueryWithoutScopes()
                ->whereKey($generation->getKey())
                ->lockForUpdate()
                ->first();

            if (
                ! $locked instanceof ImageGeneration
                && ! $locked instanceof VideoGeneration
                && ! $locked instanceof AudioGeneration
            ) {
                return false;
            }

            if ($locked->reconciled_at !== null) {
                return false;
            }

            $locked->provider_actual_cost = $providerActualCost;
            $locked->reconciled_at = now();
            $locked->save();

            if (abs($difference) < $threshold) {
                return false;
            }

            return $this->reconcileCharge->handle(
                user: $locked->user,
                difference: $difference,
                providerCost: $providerActualCost,
                idempotencyKey: $locked->reconciliationIdempotencyKey(),
                subject: $locked,
            ) !== null;
        });
    }

    /**
     * Расхождение сверки — тот случай деградации, на который кто-то реагирует.
     * Прогон без расхождений журнала не пишет: итог виден по отметкам сверки
     * в базе.
     */
    private function warnAboutDifferences(
        int $reconciledCount,
        int $differenceCount,
        int $refinedCount,
        int $differenceAmount,
    ): void {
        if ($differenceCount === 0) {
            return;
        }

        $this->logger->warning(message: 'Сверка нашла расхождение списаний с фактическим счётом провайдера.', context: [
            'reconciled_count' => $reconciledCount,
            'difference_count' => $differenceCount,
            'refined_count' => $refinedCount,
            'difference_amount' => $differenceAmount,
        ]);
    }

    /**
     * Поставить суточную сверку списаний в очередь. Работу выполняет воркер:
     * событие расписания на неё своего процесса не тратит.
     */
    public function dispatchJob(): void
    {
        self::dispatch();
    }

    /**
     * Очередь `default`: сверка одна на все домены fal и принадлежит
     * денежному контуру. Повторных
     * попыток нет: следующее событие расписания придёт по своим часам.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Default->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    /**
     * Предмет задачи — само действие: параметров у неё нет, поэтому
     * в очереди живёт не больше одной сверки.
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
        return 'billing:reconcile-media-charges';
    }

    public function getCommandDescription(): string
    {
        return 'Сверить списания за генерации медиа с фактическим счётом провайдера';
    }

    public function asCommand(Command $command): int
    {
        $result = $this->handle();

        if (! $result->isProviderAvailable) {
            $command->error('Сверка не выполнена: провайдер недоступен.');

            return Command::FAILURE;
        }

        $command->info(sprintf(
            'Сверено генераций: %d, с расхождением: %d, уточнено: %d.',
            $result->reconciledCount,
            $result->differenceCount,
            $result->refinedCount,
        ));

        return Command::SUCCESS;
    }
}

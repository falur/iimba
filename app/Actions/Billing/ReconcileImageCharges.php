<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\ChargeReconciliationResultData;
use App\Data\Provider\MediaBillingEventData;
use App\Integrations\Contracts\MediaProvider;
use App\Models\ImageGeneration;
use App\Support\ImagePricing;
use Carbon\CarbonImmutable;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Суточная сверка списаний за изображения с фактическим счётом провайдера.
 * Списывать по факту сразу нельзя: счёт появляется у провайдера позже
 * завершения запроса, поэтому сверка идёт с лагом и уточняет уже сделанное
 * списание — недостачу дописывает, переплату возвращает.
 *
 * Счёт запрашивается одним проходом за период, а не по каждому запросу
 * отдельно: провайдер ограничивает частоту обращений, и поштучный запрос
 * упирался бы в неё на первой же полусотне генераций.
 */
final class ReconcileImageCharges
{
    use AsAction;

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
        $earliest = $candidates->first();

        if (! $earliest instanceof ImageGeneration) {
            return ChargeReconciliationResultData::completed(
                reconciledCount: 0,
                differenceCount: 0,
                refinedCount: 0,
                differenceAmount: 0,
            );
        }

        $billing = $this->mediaProvider->billingEvents(
            start: $this->periodStart($earliest),
            end: now(),
        );

        if (! $billing->isAvailable) {
            return ChargeReconciliationResultData::providerUnavailable();
        }

        return $this->applyTo(candidates: $candidates, costs: $this->costsByRequestId($billing->events));
    }

    /**
     * Генерации, ждущие сверки: провайдер выдал по ним идентификатор запроса,
     * сверки ещё не было, а завершились они не позже лага и не раньше
     * предельного возраста. Мягко удалённые пользователем входят наравне
     * с остальными: списание за них сохраняется, значит и уточняться оно должно.
     *
     * @return Collection<int, ImageGeneration>
     */
    private function candidates(): Collection
    {
        return ImageGeneration::query()
            ->withTrashed()
            ->whereNotNull('provider_request_id')
            ->whereNull('reconciled_at')
            ->whereNotNull('finished_at')
            ->where(column: 'finished_at', operator: '<=', value: now()->subHours($this->config->integer('billing.reconcile_lag_hours')))
            ->where(column: 'finished_at', operator: '>=', value: now()->subDays($this->config->integer('billing.reconcile_max_age_days')))
            ->orderBy('finished_at')
            ->get();
    }

    /**
     * Начало периода счёта. Событие датировано временем запроса у провайдера,
     * а наш `finished_at` ставится после выполнения, опроса статуса и скачивания
     * результата: разойтись они могут на всё время генерации, а дольше срока
     * удержания она не живёт. Выборка кандидатов завершённых генераций пустой
     * даты не даёт; подстановка предельного возраста период только расширяет.
     */
    private function periodStart(ImageGeneration $earliest): CarbonImmutable
    {
        $finishedAt = $earliest->finished_at
            ?? now()->subDays($this->config->integer('billing.reconcile_max_age_days'));

        return $finishedAt->subMinutes($this->config->integer('billing.image_hold_lifetime_minutes'));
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
     * @param  Collection<int, ImageGeneration>  $candidates
     * @param  array<string, int>  $costs
     */
    private function applyTo(Collection $candidates, array $costs): ChargeReconciliationResultData
    {
        $reconciledCount = 0;
        $differenceCount = 0;
        $refinedCount = 0;
        $differenceAmount = 0;

        foreach ($candidates as $generation) {
            $requestId = $generation->provider_request_id;
            $costThousandths = $requestId === null ? null : ($costs[$requestId] ?? null);

            if ($costThousandths === null) {
                continue;
            }

            $providerActualCost = ImagePricing::providerCost($costThousandths);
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
     * Расхождение нашего списания с фактическим счётом. Генерация без списания —
     * ошибка, отмена или истёкшее удержание — расхождения не даёт: платить
     * за неё пользователь и не должен был.
     */
    private function differenceOf(ImageGeneration $generation, int $providerActualCost): int
    {
        if ($generation->charged_amount === null) {
            return 0;
        }

        return ImagePricing::reconciliationDifference(
            providerActualCost: $providerActualCost,
            markupPercent: $generation->markup_percent,
            chargedAmount: $generation->charged_amount,
        );
    }

    /**
     * Фактическая себестоимость и отметка сверки сохраняются одной транзакцией
     * с уточнением: помеченная сверенной генерация в выборку больше не попадёт,
     * поэтому порознь эти записи расходились бы навсегда. Возвращает `true`,
     * если уточнение проведено.
     */
    private function reconcile(ImageGeneration $generation, int $providerActualCost, int $difference): bool
    {
        $threshold = $this->config->integer('billing.reconcile_threshold_kopecks');

        return $this->connection->transaction(function () use ($generation, $providerActualCost, $difference, $threshold): bool {
            $locked = ImageGeneration::query()
                ->withTrashed()
                ->whereKey($generation->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof ImageGeneration || $locked->reconciled_at !== null) {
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
                idempotencyKey: 'image-generation:'.$locked->id.':reconcile',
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

    public function getCommandSignature(): string
    {
        return 'billing:reconcile-image-charges';
    }

    public function getCommandDescription(): string
    {
        return 'Сверить списания за изображения с фактическим счётом провайдера';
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

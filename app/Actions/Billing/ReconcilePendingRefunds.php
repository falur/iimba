<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\QueueName;
use App\Enums\RefundStatus;
use App\Integrations\Contracts\PaymentProvider;
use App\Models\PaymentRefund;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;

/**
 * Досверка возвратов, оставшихся в ожидании. Об отказе провайдер уведомлений
 * не шлёт вовсе, поэтому отменённый возврат находит только она — и она же
 * доводит до баланса исполнение, о котором уведомление не дошло. Опрашиваются
 * все возвраты в ожидании без отсрочки: в отличие от платежа, здесь никто
 * не «стоит на странице оплаты», а замороженные средства ждать не должны.
 *
 * Предельного срока у возврата нет: закрыть его по таймауту значило бы
 * разморозить средства, которые вот-вот уйдут, — поэтому провисевший дольше
 * порога остаётся в ожидании и лишь отмечается в журнале предупреждением.
 * Минутный обход видит такой возврат каждую минуту, а предупреждение о нём
 * пишется один раз: отметку о сообщённом зависании хранит сама запись.
 */
final class ReconcilePendingRefunds implements ShouldBeUnique
{
    use AsAction;

    /** Срок задачи: дольше обхода возвратов в ожидании. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 120;

    /**
     * Срок блокировки уникальности: переживает саму задачу с запасом
     * на ожидание в очереди. Секунды.
     */
    public const int JOB_UNIQUE_FOR_SECONDS = self::JOB_TIMEOUT_SECONDS + 60;

    public function __construct(
        private readonly PaymentProvider $paymentProvider,
        private readonly ApplyRefundState $applyRefundState,
    ) {}

    /**
     * Возвращает число возвратов, состояние которых удалось применить.
     */
    public function handle(): int
    {
        $applied = 0;

        foreach ($this->pendingRefunds() as $refund) {
            if ($refund->provider_refund_id === null) {
                continue;
            }

            $state = $this->paymentProvider->refundState($refund->provider_refund_id);

            if (! $state->isProviderAvailable) {
                continue;
            }

            $this->applyRefundState->handle(refundId: $refund->id, state: $state);

            $applied++;
        }

        return $applied;
    }

    /**
     * Возвраты, которых провайдер ещё не исполнил и не отменил.
     *
     * @return Collection<int, PaymentRefund>
     */
    private function pendingRefunds(): Collection
    {
        return PaymentRefund::query()
            ->where(column: 'status', operator: '=', value: RefundStatus::Pending)
            ->whereNotNull('provider_refund_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * Поставить досверку в очередь. Работу выполняет воркер: событие
     * расписания на неё своего процесса не тратит.
     */
    public function dispatchJob(): void
    {
        self::dispatch();
    }

    /**
     * Очередь `default`: работа денежного контура ни к одному
     * из медиа-доменов не принадлежит. Повторных попыток нет: следующее
     * событие расписания придёт по своим часам через минуту.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Default->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    /**
     * Предмет задачи — само действие: параметров у неё нет, поэтому
     * при минутной частоте затор в очереди не копит её дубликаты.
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
        return 'refunds:reconcile-pending';
    }

    public function getCommandDescription(): string
    {
        return 'Добрать возвраты, оставшиеся без окончательного состояния';
    }

    public function asCommand(Command $command): int
    {
        $command->info(sprintf('Применено состояний возвратов: %d.', $this->handle()));

        return Command::SUCCESS;
    }
}

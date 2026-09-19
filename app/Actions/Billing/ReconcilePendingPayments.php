<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\PaymentStatus;
use App\Enums\QueueName;
use App\Integrations\Contracts\PaymentProvider;
use App\Models\Payment;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;

/**
 * Досверка платежей, оставшихся без подтверждения. Уведомление провайдера
 * может не дойти, а пользователь — не вернуться на сайт, поэтому оплата
 * доходит до баланса и без них: состояние каждого зависшего платежа
 * спрашивается у провайдера и применяется тем же путём, что и остальные два.
 * Платёж, не оплаченный за предельный срок, применение закрывает по сроку,
 * поэтому в ожидании он не висит.
 */
final class ReconcilePendingPayments implements ShouldBeUnique
{
    use AsAction;

    /** Срок задачи: дольше обхода зависших платежей. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 120;

    /**
     * Срок блокировки уникальности: переживает саму задачу с запасом
     * на ожидание в очереди. Секунды.
     */
    public const int JOB_UNIQUE_FOR_SECONDS = self::JOB_TIMEOUT_SECONDS + 60;

    public function __construct(
        private readonly PaymentProvider $paymentProvider,
        private readonly ApplyPaymentState $applyPaymentState,
        private readonly Config $config,
    ) {}

    /**
     * Возвращает число платежей, состояние которых удалось применить.
     */
    public function handle(): int
    {
        $applied = 0;

        foreach ($this->unconfirmedPayments() as $payment) {
            if ($payment->provider_payment_id === null) {
                continue;
            }

            $state = $this->paymentProvider->paymentState($payment->provider_payment_id);

            if (! $state->isProviderAvailable) {
                continue;
            }

            $this->applyPaymentState->handle(paymentId: $payment->id, state: $state);

            $applied++;
        }

        return $applied;
    }

    /**
     * Платежи, ждущие оплаты дольше периода ожидания подтверждения. Платёж
     * моложе него досверка не трогает: пользователь ещё на странице оплаты.
     *
     * @return Collection<int, Payment>
     */
    private function unconfirmedPayments(): Collection
    {
        $waitMinutes = $this->config->integer('billing.payment_confirmation_wait_minutes');

        return Payment::query()
            ->where(column: 'status', operator: '=', value: PaymentStatus::Pending)
            ->where(column: 'created_at', operator: '<=', value: now()->subMinutes($waitMinutes))
            ->whereNotNull('provider_payment_id')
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
        return 'payments:reconcile-pending';
    }

    public function getCommandDescription(): string
    {
        return 'Добрать платежи, оставшиеся без подтверждения оплаты';
    }

    public function asCommand(Command $command): int
    {
        $command->info(sprintf('Применено состояний платежей: %d.', $this->handle()));

        return Command::SUCCESS;
    }
}

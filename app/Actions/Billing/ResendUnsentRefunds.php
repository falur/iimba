<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\QueueName;
use App\Enums\RefundStatus;
use App\Models\PaymentRefund;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Psr\Log\LoggerInterface;

/**
 * Сторож возвратов, не дошедших до провайдера. Задача отправки могла погибнуть
 * вместе с воркером, а окно между коммитом транзакции запуска и постановкой
 * задачи в очередь оставляет возврат вовсе без задачи, — и тогда удержание
 * висело бы вечно: срока у него нет, а досверка такой возврат не опрашивает,
 * потому что идентификатора возврата у провайдера ещё не существует.
 *
 * Отправка повторяется тем же ключом идемпотентности: по нему провайдер
 * возвращает уже созданный возврат, если он был создан, и создаёт его, если
 * нет. Отменой сторож возврат не закрывает: отмену ставит только вердикт
 * провайдера — разобранный ответ с состоянием «отменён», — а неизвестный исход
 * запроса означает, что возврат мог быть создан, и возврат удержания означал бы,
 * что деньги пользователю ушли, а баланс не уменьшился. Возврат, который
 * не пройдёт никогда, снимает с ожидания администратор действием карточки
 * пользователя: ошибочное удержание видно и поправимо, ошибочная отмена стоит
 * двойной выплаты и необратима.
 *
 * Возврат, провисевший без отправки дольше порога, сторож отмечает в журнале
 * предупреждением один раз — предельного срока у него по-прежнему нет.
 *
 * Отдельная от досверки возвратов операция: досверка узнаёт у провайдера судьбу
 * уже отправленного возврата, а сторож досылает тот, который до провайдера
 * не дошёл.
 */
final class ResendUnsentRefunds implements ShouldBeUnique
{
    use AsAction;

    /** Срок задачи: дольше обхода неотправленных возвратов. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 120;

    /**
     * Срок блокировки уникальности: переживает саму задачу с запасом
     * на ожидание в очереди. Секунды.
     */
    public const int JOB_UNIQUE_FOR_SECONDS = self::JOB_TIMEOUT_SECONDS + 60;

    public function __construct(
        private readonly SendRefundToProvider $sendRefundToProvider,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Возвращает число возвратов, которые удалось довести до провайдера.
     */
    public function handle(): int
    {
        $sent = 0;

        foreach ($this->unsentRefunds() as $refund) {
            $this->warnAboutLongWait($refund);

            if ($this->sendRefundToProvider->handle($refund->id)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Возврат дольше порога не доходит до провайдера. Закрыть его по сроку
     * нельзя — он мог быть создан обрывом, — поэтому порог даёт только
     * предупреждение, как и у возврата, которого провайдер держит открытым.
     *
     * Предупреждение пишется один раз: отметка о сообщённом зависании ложится
     * в запись прежде журнала, поэтому упавший прогон в худшем случае теряет
     * одну строку, но не повторяет её каждые десять минут. Отметка у обеих
     * точек общая — дошедший до провайдера возврат не сообщит о себе заново
     * через досверку.
     */
    private function warnAboutLongWait(PaymentRefund $refund): void
    {
        $thresholdMinutes = $this->config->integer('billing.refund_pending_warning_minutes');

        if (! $refund->needsLongWaitReport($thresholdMinutes)) {
            return;
        }

        $refund->long_wait_reported_at = now();
        $refund->save();

        $this->logger->warning(message: 'Возврат дольше порога не доходит до провайдера.', context: [
            'refund_id' => $refund->id,
            'payment_id' => $refund->payment_id,
            'amount' => $refund->amount,
            'threshold_minutes' => $thresholdMinutes,
        ]);
    }

    /**
     * Возвраты в ожидании, у которых идентификатора возврата у провайдера нет.
     * Заведённые недавно не берутся: их прямо сейчас отправляет своя задача,
     * и наступать на неё сторожу незачем.
     *
     * @return Collection<int, PaymentRefund>
     */
    private function unsentRefunds(): Collection
    {
        return PaymentRefund::query()
            ->where(column: 'status', operator: '=', value: RefundStatus::Pending)
            ->whereNull('provider_refund_id')
            ->where(
                column: 'created_at',
                operator: '<=',
                value: now()->subMinutes($this->config->integer('billing.refund_resend_after_minutes')),
            )
            ->with('payment.user')
            ->orderBy('id')
            ->get();
    }

    /**
     * Поставить досылку в очередь. Работу выполняет воркер: событие
     * расписания на неё своего процесса не тратит.
     */
    public function dispatchJob(): void
    {
        self::dispatch();
    }

    /**
     * Очередь `default`: работа денежного контура ни к одному
     * из медиа-доменов не принадлежит. Повторных попыток нет: следующее
     * событие расписания придёт по своим часам через десять минут.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Default->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    /**
     * Предмет задачи — само действие: параметров у неё нет, поэтому затор
     * в очереди её дубликатов не копит.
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
        return 'refunds:resend-unsent';
    }

    public function getCommandDescription(): string
    {
        return 'Дослать возвраты, не дошедшие до провайдера';
    }

    public function asCommand(Command $command): int
    {
        $command->info(sprintf('Досланных возвратов: %d.', $this->handle()));

        return Command::SUCCESS;
    }
}

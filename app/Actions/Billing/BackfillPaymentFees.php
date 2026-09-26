<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\PaymentFeeBackfillResultData;
use App\Enums\PaymentStatus;
use App\Integrations\Contracts\PaymentProvider;
use App\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Дозапрос фактической комиссии у платежей, оплаченных до её появления.
 * Комиссию называет сам провайдер в объекте платежа, и с этой версии она
 * сохраняется при подтверждении оплаты; у платежей постарше колонка пуста,
 * и в раскладку возврата они не попадают — выплату по ним посчитать нечем.
 *
 * Операция разовая и выполняется при выкате: расчёт потолка стоит на пути
 * отрисовки окна администратора, и дозапрос комиссии по каждому платежу там
 * означал бы сетевой обход на каждый рендер. Повторный запуск безопасен —
 * платёж с уже сохранённой комиссией запрос не получает.
 *
 * Каждому платежу обхода отвечает отдельный запрос к провайдеру, поэтому
 * за один запуск обходится не больше предела партии: запуск без единого довода
 * не должен упереться в ограничение частоты и молча оставить остаток платежей
 * без раскладки комиссии. Сколько платежей осталось, команда говорит сама —
 * повторный запуск продолжает с того же места, а осознанно большая партия
 * задаётся явным пределом. Предел меньше одного оставляет обход без работы,
 * а довод, целым числом не являющийся, команду останавливает: подставленный
 * вместо него предел по умолчанию обошёл бы платежи там, где их не просили.
 */
final class BackfillPaymentFees
{
    use AsAction;

    /** Сколько платежей обходится за один запуск, если предел не задан явно. */
    public const int DEFAULT_BATCH_LIMIT = 100;

    public function __construct(
        private readonly PaymentProvider $paymentProvider,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param  int  $limit  сколько платежей обойти за этот запуск; предел
     *                      меньше одного оставляет обход без работы
     */
    public function handle(int $limit = self::DEFAULT_BATCH_LIMIT): PaymentFeeBackfillResultData
    {
        $awaiting = $this->paymentsWithoutFee()->count();

        if ($limit < 1) {
            return new PaymentFeeBackfillResultData(saved: 0, remaining: $awaiting);
        }

        $saved = 0;

        foreach ($this->paymentsWithoutFee()->limit($limit)->get() as $payment) {
            if ($payment->provider_payment_id === null) {
                continue;
            }

            $state = $this->paymentProvider->paymentState($payment->provider_payment_id);

            if (! $state->isProviderAvailable || $state->paidAmount === null || $state->incomeAmount === null) {
                $this->logger->warning(message: 'Комиссию платежа узнать не удалось: платёж остаётся вне раскладки возврата.', context: [
                    'payment_id' => $payment->id,
                    'provider_payment_id' => $payment->provider_payment_id,
                ]);

                continue;
            }

            $payment->provider_fee = $state->paidAmount - $state->incomeAmount;
            $payment->save();

            $saved++;
        }

        return new PaymentFeeBackfillResultData(
            saved: $saved,
            remaining: max(0, $awaiting - $saved),
        );
    }

    /**
     * Оплаченные платежи, комиссия которых не сохранена.
     *
     * @return Builder<Payment>
     */
    private function paymentsWithoutFee(): Builder
    {
        return Payment::query()
            ->where(column: 'status', operator: '=', value: PaymentStatus::Paid)
            ->whereNull('provider_fee')
            ->whereNotNull('provider_payment_id')
            ->orderBy('id');
    }

    public function getCommandSignature(): string
    {
        return 'payments:backfill-fees'
            .' {--limit= : Сколько платежей обойти за запуск; по умолчанию '.self::DEFAULT_BATCH_LIMIT.'}';
    }

    public function getCommandDescription(): string
    {
        return 'Дозапросить фактическую комиссию у платежей, оплаченных до её появления';
    }

    public function getCommandHelp(): string
    {
        return 'Каждому платежу обхода отвечает отдельный запрос к провайдеру, поэтому за один запуск'
            .' обходится не больше '.self::DEFAULT_BATCH_LIMIT.' платежей.'
            .' Команда говорит, сколько платежей осталось: повторный запуск продолжает с того же места,'
            .' а большая партия задаётся пределом явно — `--limit=500`.'
            .' Предел меньше одного оставляет обход без работы, а предел, целым числом не являющийся,'
            .' останавливает команду.';
    }

    public function asCommand(Command $command): int
    {
        $option = $command->option('limit');
        $limit = self::DEFAULT_BATCH_LIMIT;

        if (is_string($option)) {
            $given = filter_var(value: $option, filter: FILTER_VALIDATE_INT);

            if ($given === false) {
                $command->error(sprintf(
                    'Предел задаётся целым числом, а задано «%s». Платежи не обходились:'
                    .' каждому из них отвечает отдельный запрос к провайдеру.',
                    $option,
                ));

                return Command::FAILURE;
            }

            $limit = $given;
        }

        $result = $this->handle($limit);

        $command->info(sprintf('Комиссий сохранено: %d.', $result->saved));

        if ($result->remaining > 0) {
            $command->info(sprintf(
                'Осталось платежей без комиссии: %d. Повторите запуск или задайте предел явно: --limit=%d.',
                $result->remaining,
                $result->remaining,
            ));
        }

        return Command::SUCCESS;
    }
}

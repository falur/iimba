<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\PaymentStatus;
use App\Integrations\Contracts\PaymentProvider;
use App\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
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
 */
final class BackfillPaymentFees
{
    use AsAction;

    public function __construct(
        private readonly PaymentProvider $paymentProvider,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Возвращает число платежей, комиссию которых удалось сохранить.
     */
    public function handle(): int
    {
        $saved = 0;

        foreach ($this->paymentsWithoutFee() as $payment) {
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

        return $saved;
    }

    /**
     * Оплаченные платежи, комиссия которых не сохранена.
     *
     * @return Collection<int, Payment>
     */
    private function paymentsWithoutFee(): Collection
    {
        return Payment::query()
            ->where(column: 'status', operator: '=', value: PaymentStatus::Paid)
            ->whereNull('provider_fee')
            ->whereNotNull('provider_payment_id')
            ->orderBy('id')
            ->get();
    }

    public function getCommandSignature(): string
    {
        return 'payments:backfill-fees';
    }

    public function getCommandDescription(): string
    {
        return 'Дозапросить фактическую комиссию у платежей, оплаченных до её появления';
    }

    public function asCommand(Command $command): int
    {
        $command->info(sprintf('Комиссий сохранено: %d.', $this->handle()));

        return Command::SUCCESS;
    }
}

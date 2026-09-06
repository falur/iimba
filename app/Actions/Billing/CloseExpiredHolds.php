<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Models\BalanceOperation;
use Illuminate\Console\Command;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Удержание, не закрытое за отведённое время, закрывается автоматически
 * с полным возвратом: иначе средства зависли бы недоступными. Если результат
 * придёт позже, стоимость спишется без нового удержания.
 */
final class CloseExpiredHolds
{
    use AsAction;

    public function __construct(
        private readonly ReleaseHold $releaseHold,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Возвращает число закрытых удержаний.
     */
    public function handle(): int
    {
        $closed = 0;

        $expiredHolds = BalanceOperation::query()
            ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
            ->where(column: 'status', operator: '=', value: BalanceOperationStatus::Active)
            ->whereNotNull('expires_at')
            ->where(column: 'expires_at', operator: '<=', value: now())
            ->orderBy('id')
            ->get();

        foreach ($expiredHolds as $hold) {
            if (! $this->releaseHold->handle(hold: $hold, idempotencyKey: 'hold:'.$hold->id.':expired-release')) {
                continue;
            }

            $closed++;

            $this->logger->warning(message: 'Удержание закрыто автоматически по истечении срока.', context: [
                'operation_id' => $hold->id,
            ]);
        }

        return $closed;
    }

    public function getCommandSignature(): string
    {
        return 'billing:close-expired-holds';
    }

    public function getCommandDescription(): string
    {
        return 'Закрыть удержания с истёкшим сроком с полным возвратом';
    }

    public function asCommand(Command $command): int
    {
        $command->info(sprintf('Закрыто удержаний: %d.', $this->handle()));

        return Command::SUCCESS;
    }
}

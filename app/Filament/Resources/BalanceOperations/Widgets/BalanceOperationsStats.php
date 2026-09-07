<?php

declare(strict_types=1);

namespace App\Filament\Resources\BalanceOperations\Widgets;

use App\Enums\BalanceOperationType;
use App\Filament\Resources\BalanceOperations\BalanceOperationResource;
use App\Models\BalanceOperation;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

final class BalanceOperationsStats extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $heading = 'Денежные операции за последние 30 дней';

    protected ?string $description = 'Суммы по дням, включая сегодня. Корректировки учитываются со знаком. Графики не зависят от фильтров журнала.';

    public static function canView(): bool
    {
        return BalanceOperationResource::canViewAny();
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        return [
            $this->operationStat(type: BalanceOperationType::TopUp, label: 'Пополнения', color: 'success'),
            $this->operationStat(type: BalanceOperationType::Charge, label: 'Списания', color: 'danger'),
            $this->operationStat(type: BalanceOperationType::Adjustment, label: 'Корректировки', color: 'warning'),
        ];
    }

    private function operationStat(BalanceOperationType $type, string $label, string $color): Stat
    {
        $today = now()->startOfDay();
        $from = $today->copy()->subDays(29);
        $sum = $type === BalanceOperationType::Adjustment
            ? "SUM(CASE WHEN direction = 'minus' THEN -amount ELSE amount END)"
            : 'SUM(amount)';

        $dailyAmounts = BalanceOperation::query()
            ->where(column: 'type', operator: '=', value: $type)
            ->where(column: 'created_at', operator: '>=', value: $from)
            ->where(column: 'created_at', operator: '<', value: $today->copy()->addDay())
            ->selectRaw("DATE(created_at) AS day, {$sum} AS total")
            ->groupByRaw('DATE(created_at)')
            ->pluck(column: 'total', key: 'day');

        $chart = [];

        for ($day = 0; $day < 30; $day++) {
            $amount = $dailyAmounts->get($from->copy()->addDays($day)->toDateString());
            $chart[] = is_numeric($amount) ? (int) $amount : 0;
        }

        return Stat::make(label: $label, value: Money::format(array_sum($chart)))
            ->description('По дням за 30 дней')
            ->chart(collect($chart))
            ->color($color);
    }
}

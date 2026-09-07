<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\BalanceOperationType;
use App\Filament\Resources\BalanceOperations\BalanceOperationResource;
use App\Models\BalanceOperation;
use Filament\Widgets\ChartWidget;

final class BalanceChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Денежные операции за последние 30 дней';

    protected ?string $description = 'Суммы в рублях по дням, включая сегодня. Корректировки — со знаком; удержания не учитываются.';

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return BalanceOperationResource::canViewAny();
    }

    protected function getData(): array
    {
        $from = now()->startOfDay()->subDays(29);
        $types = [BalanceOperationType::TopUp, BalanceOperationType::Charge, BalanceOperationType::Adjustment];
        $amounts = BalanceOperation::query()
            ->whereIn(column: 'type', values: $types)
            ->where(column: 'created_at', operator: '>=', value: $from)
            ->where(column: 'created_at', operator: '<', value: now()->startOfDay()->addDay())
            ->selectRaw("type || ':' || DATE(created_at) AS key, SUM(CASE WHEN type = 'adjustment' AND direction = 'minus' THEN -amount ELSE amount END) AS total")
            ->groupByRaw('type, DATE(created_at)')
            ->pluck(column: 'total', key: 'key');
        $labels = [];
        $datasets = [];
        $colors = ['#16a34a', '#dc2626', '#d97706'];

        for ($day = 0; $day < 30; $day++) {
            $labels[] = $from->copy()->addDays($day)->format('d.m');
        }

        foreach ($types as $index => $type) {
            $data = [];

            for ($day = 0; $day < 30; $day++) {
                $amount = $amounts->get($type->value.':'.$from->copy()->addDays($day)->toDateString());
                $kopecks = is_numeric($amount) ? (int) $amount : 0;
                $data[] = sprintf('%s%d.%02d', $kopecks < 0 ? '-' : '', intdiv(num1: abs($kopecks), num2: 100), abs($kopecks) % 100);
            }

            $datasets[] = ['label' => $type->label(), 'data' => $data, 'borderColor' => $colors[$index]];
        }

        return ['labels' => $labels, 'datasets' => $datasets];
    }

    protected function getType(): string
    {
        return 'line';
    }
}

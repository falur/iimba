<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Widgets\ChartWidget;

final class RegistrationsChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Регистрации за последние 30 дней';

    protected ?string $description = 'Новые пользователи по дням, включая сегодня.';

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return UserResource::canViewAny();
    }

    protected function getData(): array
    {
        $from = now()->startOfDay()->subDays(29);
        $counts = User::query()
            ->where(column: 'created_at', operator: '>=', value: $from)
            ->where(column: 'created_at', operator: '<', value: now()->startOfDay()->addDay())
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS total')
            ->groupByRaw('DATE(created_at)')
            ->pluck(column: 'total', key: 'day');
        $labels = [];
        $data = [];

        for ($day = 0; $day < 30; $day++) {
            $date = $from->copy()->addDays($day);
            $labels[] = $date->format('d.m');
            $count = $counts->get($date->toDateString());
            $data[] = is_numeric($count) ? (int) $count : 0;
        }

        return [
            'labels' => $labels,
            'datasets' => [['label' => 'Регистрации', 'data' => $data, 'borderColor' => '#6366f1']],
        ];
    }

    protected function getOptions(): array
    {
        return ['scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}

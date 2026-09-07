<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\ChatMessageRole;
use App\Filament\Resources\Chats\ChatResource;
use App\Filament\Resources\ImageGenerations\ImageGenerationResource;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ImageGeneration;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

final class GenerationStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Активность за последние 30 дней';

    protected ?string $description = 'По дате создания, включая сегодня. Генерации учитываются во всех статусах, в том числе удалённые.';

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return ChatResource::canViewAny() || ImageGenerationResource::canViewAny();
    }

    protected function getStats(): array
    {
        $from = now()->startOfDay()->subDays(29);
        $until = now()->startOfDay()->addDay();
        $stats = [];

        if (ImageGenerationResource::canViewAny()) {
            $stats[] = Stat::make(label: 'Генерации изображений', value: ImageGeneration::withTrashed()
                ->where(column: 'created_at', operator: '>=', value: $from)
                ->where(column: 'created_at', operator: '<', value: $until)->count());
        }

        if (ChatResource::canViewAny()) {
            $stats[] = Stat::make(label: 'Ответы моделей в чатах', value: ChatMessage::query()
                ->where(column: 'role', operator: '=', value: ChatMessageRole::Assistant)
                ->where(column: 'created_at', operator: '>=', value: $from)
                ->where(column: 'created_at', operator: '<', value: $until)->count());
            $stats[] = Stat::make(label: 'Новые чаты', value: Chat::withTrashed()
                ->where(column: 'created_at', operator: '>=', value: $from)
                ->where(column: 'created_at', operator: '<', value: $until)->count());
        }

        return $stats;
    }
}

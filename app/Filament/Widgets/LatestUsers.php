<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

final class LatestUsers extends TableWidget
{
    protected static ?int $sort = 4;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return UserResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Последние зарегистрированные пользователи')
            ->query(User::query()->orderByDesc('created_at')->orderByDesc('id')->limit(10))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Имя')->placeholder('Не указано'),
                TextColumn::make('email')->label('Email'),
                TextColumn::make('created_at')->label('Дата регистрации')->dateTime('d.m.Y H:i'),
            ]);
    }
}

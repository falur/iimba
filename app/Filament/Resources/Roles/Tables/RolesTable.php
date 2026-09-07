<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Название')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('permissions_count')
                    ->label('Прав')
                    ->counts('permissions')
                    ->sortable(),

                TextColumn::make('users_count')
                    ->label('Обладателей')
                    ->counts('users')
                    ->sortable(),
            ])
            ->defaultSort('id')
            ->recordActions([
                EditAction::make()->icon('heroicon-o-pencil-square')->iconButton()->tooltip('Изменить'),

                DeleteAction::make()->icon('heroicon-o-trash')->iconButton()->tooltip('Удалить')
                    ->modalDescription('Роль удаляется вместе с её назначениями пользователям.'),
            ]);
    }
}

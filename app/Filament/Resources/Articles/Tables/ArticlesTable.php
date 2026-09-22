<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Tables;

use App\Models\Article;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class ArticlesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('preview')
                    ->label('Предпоказ')
                    ->getStateUsing(fn (Article $record): ?string => $record->previewImage()?->getUrl()),

                TextColumn::make('title')
                    ->label('Заголовок')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('published_at')
                    ->label('Состояние')
                    ->badge()
                    ->formatStateUsing(fn (Article $record): string => $record->isPublished() ? 'Опубликована' : 'Черновик')
                    ->color(fn (Article $record): string => $record->isPublished() ? 'success' : 'gray'),

                TextColumn::make('published_at as published_on')
                    ->label('Дата публикации')
                    ->placeholder('—')
                    ->state(fn (Article $record): ?string => $record->published_at?->format('d.m.Y H:i')),
            ])
            ->filters([
                TernaryFilter::make('published')
                    ->label('Состояние')
                    ->placeholder('Все')
                    ->trueLabel('Опубликованные')
                    ->falseLabel('Черновики')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('published_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('published_at'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->defaultSort(column: 'created_at', direction: 'desc')
            ->recordActions([
                EditAction::make()->icon('heroicon-o-pencil-square')->iconButton()->tooltip('Изменить'),

                DeleteAction::make()->icon('heroicon-o-trash')->iconButton()->tooltip('Удалить')
                    ->modalDescription('Записка удаляется вместе с её картинками. Отменить удаление нельзя.'),
            ]);
    }
}

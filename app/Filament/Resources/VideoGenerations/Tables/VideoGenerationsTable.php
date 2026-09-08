<?php

declare(strict_types=1);

namespace App\Filament\Resources\VideoGenerations\Tables;

use App\Enums\MediaGenerationStatus;
use App\Models\VideoGeneration;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class VideoGenerationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Создана')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),

                TextColumn::make('user.email')
                    ->label('Пользователь')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('videoModel.model_code')
                    ->label('Модель')
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->formatStateUsing(fn (VideoGeneration $record): string => $record->status->label())
                    ->color(fn (VideoGeneration $record): string => match ($record->status) {
                        MediaGenerationStatus::Succeeded => 'success',
                        MediaGenerationStatus::Queued, MediaGenerationStatus::Running => 'warning',
                        MediaGenerationStatus::Failed => 'danger',
                        MediaGenerationStatus::Cancelled => 'gray',
                    }),

                TextColumn::make('duration_seconds')
                    ->label('Длительность')
                    ->suffix(' с')
                    ->sortable(),

                TextColumn::make('provider_cost')
                    ->label('Себестоимость')
                    ->placeholder('—')
                    ->formatStateUsing(fn (VideoGeneration $record): string => $record->provider_cost === null
                        ? '—'
                        : Money::format($record->provider_cost))
                    ->sortable(),

                TextColumn::make('charged_amount')
                    ->label('Наша цена')
                    ->placeholder('—')
                    ->formatStateUsing(fn (VideoGeneration $record): string => $record->charged_amount === null
                        ? '—'
                        : Money::format($record->charged_amount))
                    ->sortable(),

                TextColumn::make('provider_actual_cost')
                    ->label('Факт провайдера')
                    ->placeholder('—')
                    ->formatStateUsing(fn (VideoGeneration $record): string => $record->provider_actual_cost === null
                        ? '—'
                        : Money::format($record->provider_actual_cost))
                    ->sortable(),

                IconColumn::make('deleted_at')
                    ->label('Удалена')
                    ->boolean()
                    ->getStateUsing(fn (VideoGeneration $record): bool => $record->trashed()),

                TextColumn::make('mode')
                    ->label('Режим')
                    ->formatStateUsing(fn (VideoGeneration $record): string => $record->mode->label()),
            ])
            ->filters([
                SelectFilter::make('user_id')
                    ->label('Пользователь')
                    ->relationship(name: 'user', titleAttribute: 'email')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('video_model_id')
                    ->label('Модель')
                    ->relationship(name: 'videoModel', titleAttribute: 'model_code')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('status')
                    ->label('Статус')
                    ->options(fn (): array => array_reduce(
                        array: MediaGenerationStatus::cases(),
                        callback: static function (array $options, MediaGenerationStatus $status): array {
                            $options[$status->value] = $status->label();

                            return $options;
                        },
                        initial: [],
                    )),

                Filter::make('difference')
                    ->label('С расхождением')
                    ->query(fn (Builder $query): Builder => $query
                        ->whereNotNull('reconciled_at')
                        ->whereNotNull('provider_actual_cost')
                        ->whereNotNull('charged_amount')
                        // Цена от факта тем же целочисленным округлением вверх,
                        // что и `MediaPricing::amount()`: расхождение считается
                        // так же, как его считает сверка.
                        ->whereRaw('(provider_actual_cost * (100 + markup_percent) + 99) / 100 <> charged_amount')),

                Filter::make('period')
                    ->label('Период')
                    ->schema([
                        DatePicker::make('from')->label('С'),
                        DatePicker::make('until')->label('По'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            value: is_string($data['from'] ?? null) ? $data['from'] : null,
                            callback: fn (Builder $query, string $from): Builder => $query->whereDate(column: 'created_at', operator: '>=', value: $from),
                        )
                        ->when(
                            value: is_string($data['until'] ?? null) ? $data['until'] : null,
                            callback: fn (Builder $query, string $until): Builder => $query->whereDate(column: 'created_at', operator: '<=', value: $until),
                        )),
            ])
            ->defaultSort(column: 'created_at', direction: 'desc')
            ->recordActions([
                ViewAction::make()->icon('heroicon-o-eye')->iconButton()->tooltip('Просмотр'),
            ]);
    }
}

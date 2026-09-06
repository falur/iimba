<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImageGenerations\Tables;

use App\Enums\ImageGenerationStatus;
use App\Models\ImageGeneration;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ImageGenerationsTable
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

                TextColumn::make('imageModel.model_code')
                    ->label('Модель')
                    ->sortable(),

                TextColumn::make('mode')
                    ->label('Режим')
                    ->formatStateUsing(fn (ImageGeneration $record): string => $record->mode->label()),

                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->formatStateUsing(fn (ImageGeneration $record): string => $record->status->label())
                    ->color(fn (ImageGeneration $record): string => match ($record->status) {
                        ImageGenerationStatus::Succeeded => 'success',
                        ImageGenerationStatus::Queued, ImageGenerationStatus::Running => 'warning',
                        ImageGenerationStatus::Failed => 'danger',
                        ImageGenerationStatus::Cancelled => 'gray',
                    }),

                TextColumn::make('prompt')
                    ->label('Промпт')
                    ->limit(60)
                    ->searchable()
                    ->wrap(),

                TextColumn::make('provider_cost')
                    ->label('Себестоимость')
                    ->placeholder('—')
                    ->formatStateUsing(fn (ImageGeneration $record): string => $record->provider_cost === null
                        ? '—'
                        : Money::format($record->provider_cost))
                    ->sortable(),

                TextColumn::make('provider_actual_cost')
                    ->label('Факт провайдера')
                    ->placeholder('—')
                    ->formatStateUsing(fn (ImageGeneration $record): string => $record->provider_actual_cost === null
                        ? '—'
                        : Money::format($record->provider_actual_cost))
                    ->sortable(),

                TextColumn::make('charged_amount')
                    ->label('Наша цена')
                    ->placeholder('—')
                    ->formatStateUsing(fn (ImageGeneration $record): string => $record->charged_amount === null
                        ? '—'
                        : Money::format($record->charged_amount))
                    ->sortable(),

                IconColumn::make('deleted_at')
                    ->label('Удалена')
                    ->boolean()
                    ->getStateUsing(fn (ImageGeneration $record): bool => $record->trashed()),
            ])
            ->filters([
                SelectFilter::make('user_id')
                    ->label('Пользователь')
                    ->relationship(name: 'user', titleAttribute: 'email')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('image_model_id')
                    ->label('Модель')
                    ->relationship(name: 'imageModel', titleAttribute: 'model_code')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('status')
                    ->label('Статус')
                    ->options(fn (): array => array_reduce(
                        array: ImageGenerationStatus::cases(),
                        callback: static function (array $options, ImageGenerationStatus $status): array {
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
                        // что и `ImagePricing::amount()`: расхождение считается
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
                ViewAction::make(),
            ]);
    }
}

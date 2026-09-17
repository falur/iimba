<?php

declare(strict_types=1);

namespace App\Filament\Resources\BalanceOperations\Tables;

use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationType;
use App\Models\BalanceOperation;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BalanceOperationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Дата')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),

                TextColumn::make('user.email')
                    ->label('Пользователь')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('type')
                    ->label('Вид')
                    ->badge()
                    ->formatStateUsing(fn (BalanceOperation $record): string => $record->type->label())
                    ->color(fn (BalanceOperation $record): string => match ($record->type) {
                        BalanceOperationType::TopUp => 'success',
                        BalanceOperationType::Charge => 'danger',
                        BalanceOperationType::Adjustment => 'warning',
                        BalanceOperationType::Reconciliation => 'info',
                        BalanceOperationType::Refund, BalanceOperationType::RefundFee => 'danger',
                        BalanceOperationType::Hold, BalanceOperationType::HoldRelease => 'gray',
                    }),

                TextColumn::make('amount')
                    ->label('Сумма')
                    ->sortable()
                    ->formatStateUsing(fn (BalanceOperation $record): string => sprintf(
                        '%s%s',
                        $record->direction === BalanceOperationDirection::Minus ? '−' : '+',
                        Money::format($record->amount),
                    )),

                TextColumn::make('provider_cost')
                    ->label('Себестоимость')
                    ->placeholder('—')
                    ->formatStateUsing(fn (BalanceOperation $record): string => $record->provider_cost === null
                        ? '—'
                        : Money::format($record->provider_cost)),

                TextColumn::make('status')
                    ->label('Состояние')
                    ->formatStateUsing(fn (BalanceOperation $record): string => $record->status->label()),

                TextColumn::make('author.email')
                    ->label('Автор')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('user_id')
                    ->label('Пользователь')
                    ->relationship(name: 'user', titleAttribute: 'email')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('type')
                    ->label('Вид операции')
                    ->options(fn (): array => array_reduce(
                        array: BalanceOperationType::cases(),
                        callback: static function (array $options, BalanceOperationType $type): array {
                            $options[$type->value] = $type->label();

                            return $options;
                        },
                        initial: [],
                    )),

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
                ViewAction::make()->icon('heroicon-o-eye')->iconButton()->tooltip('Просмотр')
                    ->modalHeading('Денежная операция')
                    ->schema([
                        TextEntry::make('created_at')->label('Дата')->dateTime('d.m.Y H:i:s'),
                        TextEntry::make('user.email')->label('Пользователь'),
                        TextEntry::make('type')
                            ->label('Вид')
                            ->formatStateUsing(fn (BalanceOperation $record): string => $record->type->label()),
                        TextEntry::make('amount')
                            ->label('Сумма')
                            ->formatStateUsing(fn (BalanceOperation $record): string => Money::format($record->amount)),
                        TextEntry::make('provider_cost')
                            ->label('Себестоимость провайдера')
                            ->placeholder('—')
                            ->formatStateUsing(fn (BalanceOperation $record): string => $record->provider_cost === null
                                ? '—'
                                : Money::format($record->provider_cost)),
                        TextEntry::make('idempotency_key')->label('Ключ идемпотентности'),
                        TextEntry::make('subject_type')->label('Связанная генерация')->placeholder('—'),
                        TextEntry::make('author.email')->label('Автор корректировки')->placeholder('—'),
                        TextEntry::make('reason')->label('Причина')->placeholder('—'),
                        TextEntry::make('expires_at')->label('Срок удержания')->dateTime('d.m.Y H:i')->placeholder('—'),
                        TextEntry::make('closed_at')->label('Закрыта')->dateTime('d.m.Y H:i')->placeholder('—'),
                    ]),
            ]);
    }
}

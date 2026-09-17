<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\RelationManagers;

use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationType;
use App\Models\BalanceOperation;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * История денежных операций аккаунта в его карточке. Только чтение:
 * ошибочная операция исправляется новой корректировкой. Доступ закрыт
 * правом просмотра журнала: его проверяет сам Filament по политике связи.
 */
class BalanceOperationsRelationManager extends RelationManager
{
    protected static string $relationship = 'balanceOperations';

    protected static ?string $title = 'История операций';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Дата')
                    ->dateTime('d.m.Y H:i')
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
                    ->formatStateUsing(fn (BalanceOperation $record): string => sprintf(
                        '%s%s',
                        $record->direction === BalanceOperationDirection::Minus ? '−' : '+',
                        Money::format($record->amount),
                    )),

                TextColumn::make('status')
                    ->label('Состояние')
                    ->formatStateUsing(fn (BalanceOperation $record): string => $record->status->label()),

                TextColumn::make('reason')
                    ->label('Причина')
                    ->placeholder('—')
                    ->wrap(),

                TextColumn::make('author.email')
                    ->label('Автор')
                    ->placeholder('—'),
            ])
            ->defaultSort(column: 'created_at', direction: 'desc')
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}

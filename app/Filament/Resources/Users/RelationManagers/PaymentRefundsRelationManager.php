<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\RelationManagers;

use App\Enums\RefundStatus;
use App\Models\PaymentRefund;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Возвраты по платежам аккаунта в его карточке. Только чтение: и запуск
 * возврата, и отмена застрявшего — отдельные действия карточки, а судьбу
 * отправленного возврата дальше решает ЮKassa. Список здесь и показывает
 * администратору, какой возврат он выбирает в отмене.
 */
class PaymentRefundsRelationManager extends RelationManager
{
    protected static string $relationship = 'paymentRefunds';

    protected static ?string $title = 'Возвраты';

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

                TextColumn::make('amount')
                    ->label('Списано с баланса')
                    ->formatStateUsing(fn (PaymentRefund $record): string => Money::format($record->amount)),

                TextColumn::make('payout_amount')
                    ->label('Ушло пользователю')
                    ->formatStateUsing(fn (PaymentRefund $record): string => Money::format($record->payout_amount)),

                TextColumn::make('fee_amount')
                    ->label('Комиссия ЮKassa')
                    ->formatStateUsing(fn (PaymentRefund $record): string => Money::format($record->fee_amount)),

                TextColumn::make('status')
                    ->label('Состояние')
                    ->badge()
                    ->formatStateUsing(fn (PaymentRefund $record): string => $record->status->label())
                    ->color(fn (PaymentRefund $record): string => match ($record->status) {
                        RefundStatus::Succeeded => 'success',
                        RefundStatus::Canceled => 'danger',
                        RefundStatus::Pending => 'gray',
                    }),

                TextColumn::make('origin')
                    ->label('Источник')
                    ->formatStateUsing(fn (PaymentRefund $record): string => $record->origin->label()),

                TextColumn::make('reason')
                    ->label('Причина')
                    ->placeholder('—')
                    ->wrap(),

                TextColumn::make('cancellation_reason')
                    ->label('Причина отказа')
                    ->placeholder('—'),
            ])
            ->defaultSort(column: 'created_at', direction: 'desc')
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}

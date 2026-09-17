<?php

declare(strict_types=1);

namespace App\Filament\Resources\Payments\Tables;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.email')
                    ->label('Пользователь')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('amount')
                    ->label('Сумма')
                    ->sortable()
                    ->formatStateUsing(fn (Payment $record): string => Money::format($record->amount)),

                TextColumn::make('provider_fee')
                    ->label('Комиссия ЮKassa')
                    ->placeholder('—')
                    ->formatStateUsing(fn (Payment $record): ?string => $record->provider_fee === null
                        ? null
                        : Money::format($record->provider_fee)),

                TextColumn::make('status')
                    ->label('Состояние')
                    ->badge()
                    ->formatStateUsing(fn (Payment $record): string => $record->status->label())
                    ->color(fn (Payment $record): string => match ($record->status) {
                        PaymentStatus::Paid => 'success',
                        PaymentStatus::Canceled => 'danger',
                        PaymentStatus::Pending => 'gray',
                    }),

                TextColumn::make('provider_payment_id')
                    ->label('Идентификатор платежа ЮKassa')
                    ->placeholder('—')
                    ->searchable()
                    ->copyable(),

                TextColumn::make('created_at')
                    ->label('Создан')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),

                TextColumn::make('paid_at')
                    ->label('Оплачен')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Состояние')
                    ->options(fn (): array => array_reduce(
                        array: PaymentStatus::cases(),
                        callback: static function (array $options, PaymentStatus $status): array {
                            $options[$status->value] = $status->label();

                            return $options;
                        },
                        initial: [],
                    )),
            ])
            ->defaultSort(column: 'created_at', direction: 'desc')
            ->recordActions([
                ViewAction::make()->icon('heroicon-o-eye')->iconButton()->tooltip('Просмотр')
                    ->modalHeading('Платёж')
                    ->schema([
                        TextEntry::make('created_at')->label('Создан')->dateTime('d.m.Y H:i:s'),
                        TextEntry::make('user.email')->label('Пользователь'),
                        TextEntry::make('amount')
                            ->label('Сумма')
                            ->formatStateUsing(fn (Payment $record): string => Money::format($record->amount)),
                        TextEntry::make('status')
                            ->label('Состояние')
                            ->formatStateUsing(fn (Payment $record): string => $record->status->label()),
                        TextEntry::make('provider_fee')
                            ->label('Комиссия ЮKassa за приём платежа')
                            ->placeholder('—')
                            ->formatStateUsing(fn (Payment $record): ?string => $record->provider_fee === null
                                ? null
                                : Money::format($record->provider_fee)),
                        TextEntry::make('provider_payment_id')->label('Идентификатор платежа ЮKassa')->placeholder('—'),
                        TextEntry::make('idempotency_key')->label('Ключ идемпотентности'),
                        TextEntry::make('cancellation_reason')->label('Причина отмены')->placeholder('—'),
                        TextEntry::make('paid_at')->label('Оплачен')->dateTime('d.m.Y H:i:s')->placeholder('—'),
                        RepeatableEntry::make('refunds')
                            ->label('Возвраты по платежу')
                            ->placeholder('—')
                            ->schema([
                                TextEntry::make('created_at')->label('Дата')->dateTime('d.m.Y H:i'),
                                TextEntry::make('amount')
                                    ->label('Списано с баланса')
                                    ->formatStateUsing(fn (PaymentRefund $record): string => Money::format($record->amount)),
                                TextEntry::make('payout_amount')
                                    ->label('Ушло пользователю')
                                    ->formatStateUsing(fn (PaymentRefund $record): string => Money::format($record->payout_amount)),
                                TextEntry::make('fee_amount')
                                    ->label('Комиссия ЮKassa')
                                    ->formatStateUsing(fn (PaymentRefund $record): string => Money::format($record->fee_amount)),
                                TextEntry::make('status')
                                    ->label('Состояние')
                                    ->formatStateUsing(fn (PaymentRefund $record): string => $record->status->label()),
                                TextEntry::make('origin')
                                    ->label('Источник')
                                    ->formatStateUsing(fn (PaymentRefund $record): string => $record->origin->label()),
                                TextEntry::make('cancellation_reason')->label('Причина отказа')->placeholder('—'),
                            ]),
                    ]),
            ]);
    }
}

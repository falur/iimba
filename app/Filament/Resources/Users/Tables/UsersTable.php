<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Tables;

use App\Actions\Auth\BlockUser;
use App\Actions\Auth\ClearUserPassword;
use App\Actions\Auth\UnblockUser;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\Guard;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('email')
                    ->label('Адрес почты')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Имя')
                    ->searchable()
                    ->placeholder('не указано'),

                TextColumn::make('balance')
                    ->label('Баланс')
                    ->sortable()
                    ->formatStateUsing(fn (User $record): string => Money::format($record->balance))
                    ->color(fn (User $record): string => $record->balance < 0 ? 'danger' : 'gray'),

                TextColumn::make('roles.name')
                    ->label('Роли')
                    ->badge()
                    ->placeholder('нет'),

                IconColumn::make('blocked_at')
                    ->label('Заблокирован')
                    ->boolean()
                    ->trueIcon('heroicon-o-lock-closed')
                    ->falseIcon('heroicon-o-lock-open')
                    ->getStateUsing(fn (User $record): bool => $record->isBlocked()),

                TextColumn::make('created_at')
                    ->label('Дата регистрации')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('blocked_at')
                    ->label('Блокировка')
                    ->placeholder('Все')
                    ->trueLabel('Только заблокированные')
                    ->falseLabel('Только активные')
                    ->nullable(),
            ])
            ->defaultSort(column: 'created_at', direction: 'desc')
            ->recordActions([
                EditAction::make(),

                Action::make('block')
                    ->label('Заблокировать')
                    ->icon('heroicon-o-lock-closed')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Заблокировать аккаунт')
                    ->modalDescription('Аккаунту перестанут приходить коды входа, а его текущая сессия прекратится.')
                    ->authorize('block')
                    ->visible(fn (User $record): bool => ! $record->isBlocked())
                    ->action(fn (User $record, BlockUser $blockUser, Guard $guard) => $blockUser->handle(account: $record, administrator: self::administrator($guard))),

                Action::make('unblock')
                    ->label('Разблокировать')
                    ->icon('heroicon-o-lock-open')
                    ->requiresConfirmation()
                    ->modalHeading('Снять блокировку')
                    ->modalDescription('Вход в сервис заработает как обычно.')
                    ->authorize('unblock')
                    ->visible(fn (User $record): bool => $record->isBlocked())
                    ->action(fn (User $record, UnblockUser $unblockUser, Guard $guard) => $unblockUser->handle(account: $record, administrator: self::administrator($guard))),

                Action::make('clearPassword')
                    ->label('Снять пароль')
                    ->icon('heroicon-o-key')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Снять пароль')
                    ->modalDescription('Аккаунт останется обычным пользователем и будет заходить по коду, но вход в административную часть ему закроется.')
                    ->authorize('update')
                    ->visible(fn (User $record): bool => $record->password !== null)
                    ->action(fn (User $record, ClearUserPassword $clearUserPassword, Guard $guard) => $clearUserPassword->handle(account: $record, administrator: self::administrator($guard))),

                DeleteAction::make()
                    ->modalDescription('Аккаунт и его данные удаляются безвозвратно.'),
            ]);
    }

    /**
     * Администратор, от имени которого выполняется действие.
     */
    private static function administrator(Guard $guard): User
    {
        $administrator = $guard->user();

        if (! $administrator instanceof User) {
            abort(403);
        }

        return $administrator;
    }
}

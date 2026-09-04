<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Tables;

use App\Actions\Auth\BlockUser;
use App\Actions\Auth\ClearUserPassword;
use App\Actions\Auth\UnblockUser;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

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
            ->defaultSort('created_at', 'desc')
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
                    ->action(fn (User $record) => BlockUser::run($record, self::administrator())),

                Action::make('unblock')
                    ->label('Разблокировать')
                    ->icon('heroicon-o-lock-open')
                    ->requiresConfirmation()
                    ->modalHeading('Снять блокировку')
                    ->modalDescription('Вход в сервис заработает как обычно.')
                    ->authorize('unblock')
                    ->visible(fn (User $record): bool => $record->isBlocked())
                    ->action(fn (User $record) => UnblockUser::run($record, self::administrator())),

                Action::make('clearPassword')
                    ->label('Снять пароль')
                    ->icon('heroicon-o-key')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Снять пароль')
                    ->modalDescription('Аккаунт останется обычным пользователем и будет заходить по коду, но вход в административную часть ему закроется.')
                    ->authorize('update')
                    ->visible(fn (User $record): bool => $record->password !== null)
                    ->action(fn (User $record) => ClearUserPassword::run($record, self::administrator())),

                DeleteAction::make()
                    ->modalDescription('Аккаунт и его данные удаляются безвозвратно.'),
            ]);
    }

    /**
     * Администратор, от имени которого выполняется действие.
     */
    private static function administrator(): User
    {
        $administrator = Auth::user();

        if (! $administrator instanceof User) {
            abort(403);
        }

        return $administrator;
    }
}

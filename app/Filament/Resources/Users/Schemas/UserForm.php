<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Role;
use App\Models\User;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('email')
                    ->label('Адрес почты')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),

                TextInput::make('name')
                    ->label('Имя')
                    ->maxLength(255)
                    ->helperText('Пользователь указывает имя сам при первом входе.'),

                Select::make('roles')
                    ->label('Роли')
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->preload()
                    ->disableOptionWhen(
                        fn (string $value, ?User $record): bool => self::isProtectedAdministratorRole($value, $record),
                    )
                    ->helperText(
                        fn (?User $record): ?string => self::isLastAdministratorEditingSelf($record)
                            ? 'Вы последний обладатель системной роли: снять её с себя нельзя.'
                            : null,
                    )
                    ->rules([
                        fn (?User $record): Closure => self::keepAdministratorRoleRule($record),
                    ]),

                TextInput::make('password')
                    ->label('Новый пароль')
                    ->password()
                    ->revealable()
                    ->maxLength(255)
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText('Пустое поле оставляет прежний пароль. Пароль нужен только для входа в административную часть.'),
            ]);
    }

    /**
     * Запрет отражён и в интерфейсе, и в проверке сохранения: отключённый вариант
     * в списке не мешает отправить форму в обход интерфейса.
     */
    private static function keepAdministratorRoleRule(?User $record): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if (! self::isLastAdministratorEditingSelf($record)) {
                return;
            }

            $selected = [];

            foreach (Arr::wrap($value) as $role) {
                if (is_int($role) || is_string($role)) {
                    $selected[] = (int) $role;
                }
            }

            if (! in_array(Role::ADMINISTRATOR_ID, $selected, true)) {
                $fail('Последний обладатель системной роли не может снять её с себя.');
            }
        };
    }

    /**
     * Системная роль, которую нельзя снять: последний её обладатель редактирует себя.
     */
    private static function isProtectedAdministratorRole(string $value, ?User $record): bool
    {
        if ((int) $value !== Role::ADMINISTRATOR_ID) {
            return false;
        }

        return self::isLastAdministratorEditingSelf($record);
    }

    /**
     * Редактирует ли последний администратор собственную карточку.
     */
    private static function isLastAdministratorEditingSelf(?User $record): bool
    {
        $administrator = Auth::user();

        if (! $record instanceof User || ! $administrator instanceof User) {
            return false;
        }

        return ! $administrator->can('revokeAdministratorRole', $record);
    }
}

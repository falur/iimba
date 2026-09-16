<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Role;
use App\Models\User;
use App\Support\Money;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Support\Arr;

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
                    ->relationship(name: 'roles', titleAttribute: 'name')
                    ->multiple()
                    ->preload()
                    ->disableOptionWhen(
                        fn (string $value, ?User $record, Guard $guard): bool => self::isProtectedAdministratorRole(value: $value, record: $record, guard: $guard),
                    )
                    ->helperText(
                        fn (?User $record, Guard $guard): ?string => self::isLastAdministratorEditingSelf(record: $record, guard: $guard)
                            ? 'Вы последний обладатель системной роли: снять её с себя нельзя.'
                            : null,
                    )
                    ->rules([
                        fn (?User $record, Guard $guard): Closure => self::keepAdministratorRoleRule(record: $record, guard: $guard),
                    ]),

                TextInput::make('balance')
                    ->label('Баланс')
                    ->formatStateUsing(fn (?User $record): string => $record instanceof User
                        ? sprintf(
                            '%s (доступно %s)',
                            Money::format($record->balance),
                            Money::format($record->availableBalance()),
                        )
                        : Money::format(0))
                    ->disabled()
                    ->dehydrated(false)
                    ->helperText('Баланс меняется только корректировкой: она попадает в журнал операций.'),

                TextInput::make('permanent_login_code')
                    ->label('Постоянный код входа')
                    ->password()
                    ->revealable()
                    ->copyable()
                    ->readOnly()
                    ->dehydrated(false)
                    ->formatStateUsing(fn (?User $record): ?string => $record?->permanent_login_code)
                    ->visible(fn (?User $record): bool => $record instanceof User && $record->canLoginWithPermanentCode())
                    ->helperText('Код не истекает и работает до отзыва. Раскройте его и передайте проверяющему.'),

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
    private static function keepAdministratorRoleRule(?User $record, Guard $guard): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($record, $guard): void {
            if (! self::isLastAdministratorEditingSelf(record: $record, guard: $guard)) {
                return;
            }

            $selected = [];

            foreach (Arr::wrap($value) as $role) {
                if (is_int($role) || is_string($role)) {
                    $selected[] = (int) $role;
                }
            }

            if (! in_array(needle: Role::ADMINISTRATOR_ID, haystack: $selected, strict: true)) {
                $fail('Последний обладатель системной роли не может снять её с себя.');
            }
        };
    }

    /**
     * Системная роль, которую нельзя снять: последний её обладатель редактирует себя.
     */
    private static function isProtectedAdministratorRole(string $value, ?User $record, Guard $guard): bool
    {
        if ((int) $value !== Role::ADMINISTRATOR_ID) {
            return false;
        }

        return self::isLastAdministratorEditingSelf(record: $record, guard: $guard);
    }

    /**
     * Редактирует ли последний администратор собственную карточку.
     */
    private static function isLastAdministratorEditingSelf(?User $record, Guard $guard): bool
    {
        $administrator = $guard->user();

        if (! $record instanceof User || ! $administrator instanceof User) {
            return false;
        }

        return ! $administrator->can(abilities: 'revokeAdministratorRole', arguments: $record);
    }
}

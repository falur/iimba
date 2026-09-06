<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Schemas;

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Auth\Guard;
use Spatie\Permission\Models\Permission as PermissionRecord;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Название')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->disabled(fn (?Role $record, Guard $guard): bool => ! self::canRename(record: $record, guard: $guard))
                    ->dehydrated(fn (?Role $record, Guard $guard): bool => self::canRename(record: $record, guard: $guard))
                    ->helperText(
                        fn (?Role $record): ?string => $record?->isAdministrator() === true
                            ? 'Системная роль: название не меняется.'
                            : null,
                    ),

                CheckboxList::make('permissions')
                    ->label('Права')
                    ->relationship(name: 'permissions', titleAttribute: 'name')
                    ->getOptionLabelFromRecordUsing(
                        fn (PermissionRecord $record): string => Permission::labelFor($record->name),
                    )
                    ->columns(2)
                    ->bulkToggleable()
                    ->helperText(
                        fn (?Role $record): string => $record?->isAdministrator() === true
                            ? 'Системная роль даёт полный доступ независимо от набора прав.'
                            : 'Перечень прав фиксирован и меняется выпуском новой версии.',
                    ),
            ]);
    }

    /**
     * Можно ли переименовать роль. У новой роли название задаётся всегда.
     */
    private static function canRename(?Role $record, Guard $guard): bool
    {
        if (! $record instanceof Role) {
            return true;
        }

        $administrator = $guard->user();

        return $administrator instanceof User && $administrator->can(abilities: 'rename', arguments: $record);
    }
}

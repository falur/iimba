<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Schemas;

use App\Enums\Permission;
use App\Models\Role;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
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
                    ->disabled(fn (?Role $record): bool => ! self::canRename($record))
                    ->dehydrated(fn (?Role $record): bool => self::canRename($record))
                    ->helperText(
                        fn (?Role $record): ?string => $record?->isAdministrator() === true
                            ? 'Системная роль: название не меняется.'
                            : null,
                    ),

                CheckboxList::make('permissions')
                    ->label('Права')
                    ->relationship('permissions', 'name')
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
    private static function canRename(?Role $record): bool
    {
        if (! $record instanceof Role) {
            return true;
        }

        return Auth::user()?->can('rename', $record) === true;
    }
}

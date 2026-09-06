<?php

declare(strict_types=1);

namespace App\Filament\Resources\BalanceOperations;

use App\Filament\Resources\BalanceOperations\Pages\ListBalanceOperations;
use App\Filament\Resources\BalanceOperations\Tables\BalanceOperationsTable;
use App\Models\BalanceOperation;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class BalanceOperationResource extends Resource
{
    protected static ?string $model = BalanceOperation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Денежные операции';

    protected static ?string $modelLabel = 'операцию';

    protected static ?string $pluralModelLabel = 'денежные операции';

    protected static ?int $navigationSort = 40;

    /**
     * Записи журнала не создаются и не редактируются из административной части,
     * поэтому у ресурса есть только список с карточкой в модальном окне.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return BalanceOperationsTable::configure($table);
    }

    /**
     * @return array<class-string, class-string>
     */
    public static function getRelations(): array
    {
        return [];
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListBalanceOperations::route('/'),
        ];
    }
}

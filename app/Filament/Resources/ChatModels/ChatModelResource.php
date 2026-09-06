<?php

declare(strict_types=1);

namespace App\Filament\Resources\ChatModels;

use App\Filament\Resources\ChatModels\Pages\EditChatModel;
use App\Filament\Resources\ChatModels\Pages\ListChatModels;
use App\Filament\Resources\ChatModels\Schemas\ChatModelForm;
use App\Filament\Resources\ChatModels\Tables\ChatModelsTable;
use App\Models\ChatModel;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ChatModelResource extends Resource
{
    protected static ?string $model = ChatModel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static ?string $recordTitleAttribute = 'model_code';

    protected static ?string $navigationLabel = 'Чат-модели';

    protected static ?string $modelLabel = 'чат-модель';

    protected static ?string $pluralModelLabel = 'чат-модели';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return ChatModelForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ChatModelsTable::configure($table);
    }

    /**
     * @return array<class-string, class-string>
     */
    public static function getRelations(): array
    {
        return [];
    }

    /**
     * Создание и удаление моделей из административной части недоступны:
     * состав каталога задаётся приложением.
     *
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListChatModels::route('/'),
            'edit' => EditChatModel::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['model_code', 'provider_name', 'name'];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioModels;

use App\Filament\Resources\AudioModels\Pages\EditAudioModel;
use App\Filament\Resources\AudioModels\Pages\ListAudioModels;
use App\Filament\Resources\AudioModels\Schemas\AudioModelForm;
use App\Filament\Resources\AudioModels\Tables\AudioModelsTable;
use App\Models\AudioModel;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class AudioModelResource extends Resource
{
    protected static ?string $model = AudioModel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMusicalNote;

    protected static ?string $recordTitleAttribute = 'model_code';

    protected static ?string $navigationLabel = 'Модели аудио';

    protected static ?string $modelLabel = 'модель аудио';

    protected static ?string $pluralModelLabel = 'модели аудио';

    protected static ?int $navigationSort = 51;

    public static function form(Schema $schema): Schema
    {
        return AudioModelForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AudioModelsTable::configure($table);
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
            'index' => ListAudioModels::route('/'),
            'edit' => EditAudioModel::route('/{record}/edit'),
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

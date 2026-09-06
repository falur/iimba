<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImageModels;

use App\Filament\Resources\ImageModels\Pages\EditImageModel;
use App\Filament\Resources\ImageModels\Pages\ListImageModels;
use App\Filament\Resources\ImageModels\Schemas\ImageModelForm;
use App\Filament\Resources\ImageModels\Tables\ImageModelsTable;
use App\Models\ImageModel;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ImageModelResource extends Resource
{
    protected static ?string $model = ImageModel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $recordTitleAttribute = 'model_code';

    protected static ?string $navigationLabel = 'Модели изображений';

    protected static ?string $modelLabel = 'модель изображений';

    protected static ?string $pluralModelLabel = 'модели изображений';

    protected static ?int $navigationSort = 31;

    public static function form(Schema $schema): Schema
    {
        return ImageModelForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ImageModelsTable::configure($table);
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
            'index' => ListImageModels::route('/'),
            'edit' => EditImageModel::route('/{record}/edit'),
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

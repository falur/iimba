<?php

declare(strict_types=1);

namespace App\Filament\Resources\VideoModels;

use App\Filament\Resources\VideoModels\Pages\EditVideoModel;
use App\Filament\Resources\VideoModels\Pages\ListVideoModels;
use App\Filament\Resources\VideoModels\Schemas\VideoModelForm;
use App\Filament\Resources\VideoModels\Tables\VideoModelsTable;
use App\Models\VideoModel;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class VideoModelResource extends Resource
{
    protected static ?string $model = VideoModel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFilm;

    protected static ?string $recordTitleAttribute = 'model_code';

    protected static ?string $navigationLabel = 'Модели видео';

    protected static ?string $modelLabel = 'модель видео';

    protected static ?string $pluralModelLabel = 'модели видео';

    protected static ?int $navigationSort = 41;

    public static function form(Schema $schema): Schema
    {
        return VideoModelForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VideoModelsTable::configure($table);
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
            'index' => ListVideoModels::route('/'),
            'edit' => EditVideoModel::route('/{record}/edit'),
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

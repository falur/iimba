<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImageGenerations;

use App\Filament\Resources\ImageGenerations\Pages\ListImageGenerations;
use App\Filament\Resources\ImageGenerations\Pages\ViewImageGeneration;
use App\Filament\Resources\ImageGenerations\Schemas\ImageGenerationInfolist;
use App\Filament\Resources\ImageGenerations\Tables\ImageGenerationsTable;
use App\Models\ImageGeneration;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ImageGenerationResource extends Resource
{
    protected static ?string $model = ImageGeneration::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $recordTitleAttribute = 'prompt';

    protected static ?string $navigationLabel = 'Генерации изображений';

    protected static ?string $modelLabel = 'генерация изображения';

    protected static ?string $pluralModelLabel = 'генерации изображений';

    protected static ?int $navigationSort = 36;

    /**
     * Генерации только читаются: форма редактирования разделу не нужна.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ImageGenerationInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ImageGenerationsTable::configure($table);
    }

    /**
     * Удалённая пользователем генерация из административной части не исчезает:
     * по ней разбирают спорные списания. Файлов у неё уже нет.
     *
     * @return Builder<ImageGeneration>
     */
    public static function getEloquentQuery(): Builder
    {
        return ImageGeneration::query()->withoutGlobalScope(SoftDeletingScope::class);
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
            'index' => ListImageGenerations::route('/'),
            'view' => ViewImageGeneration::route('/{record}'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['prompt'];
    }
}

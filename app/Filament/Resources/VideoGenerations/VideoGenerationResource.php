<?php

declare(strict_types=1);

namespace App\Filament\Resources\VideoGenerations;

use App\Filament\Resources\VideoGenerations\Pages\ListVideoGenerations;
use App\Filament\Resources\VideoGenerations\Pages\ViewVideoGeneration;
use App\Filament\Resources\VideoGenerations\Schemas\VideoGenerationInfolist;
use App\Filament\Resources\VideoGenerations\Tables\VideoGenerationsTable;
use App\Models\VideoGeneration;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class VideoGenerationResource extends Resource
{
    protected static ?string $model = VideoGeneration::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedVideoCamera;

    protected static ?string $recordTitleAttribute = 'prompt';

    protected static ?string $navigationLabel = 'Генерации видео';

    protected static ?string $modelLabel = 'генерация видео';

    protected static ?string $pluralModelLabel = 'генерации видео';

    protected static ?int $navigationSort = 46;

    /**
     * Генерации только читаются: форма редактирования разделу не нужна.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return VideoGenerationInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VideoGenerationsTable::configure($table);
    }

    /**
     * Удалённая пользователем генерация из административной части не исчезает:
     * по ней разбирают спорные списания. Файлов у неё уже нет.
     *
     * @return Builder<VideoGeneration>
     */
    public static function getEloquentQuery(): Builder
    {
        return VideoGeneration::query()->withoutGlobalScope(SoftDeletingScope::class);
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
            'index' => ListVideoGenerations::route('/'),
            'view' => ViewVideoGeneration::route('/{record}'),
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

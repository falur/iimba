<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioGenerations;

use App\Filament\Resources\AudioGenerations\Pages\ListAudioGenerations;
use App\Filament\Resources\AudioGenerations\Pages\ViewAudioGeneration;
use App\Filament\Resources\AudioGenerations\Schemas\AudioGenerationInfolist;
use App\Filament\Resources\AudioGenerations\Tables\AudioGenerationsTable;
use App\Models\AudioGeneration;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class AudioGenerationResource extends Resource
{
    protected static ?string $model = AudioGeneration::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMicrophone;

    protected static ?string $recordTitleAttribute = 'prompt';

    protected static ?string $navigationLabel = 'Генерации аудио';

    protected static ?string $modelLabel = 'генерация аудио';

    protected static ?string $pluralModelLabel = 'генерации аудио';

    protected static ?int $navigationSort = 56;

    /**
     * Генерации только читаются: форма редактирования разделу не нужна.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return AudioGenerationInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AudioGenerationsTable::configure($table);
    }

    /**
     * Удалённая пользователем генерация из административной части не исчезает:
     * по ней разбирают спорные списания. Файла у неё уже нет.
     *
     * @return Builder<AudioGeneration>
     */
    public static function getEloquentQuery(): Builder
    {
        return AudioGeneration::query()->withoutGlobalScope(SoftDeletingScope::class);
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
            'index' => ListAudioGenerations::route('/'),
            'view' => ViewAudioGeneration::route('/{record}'),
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

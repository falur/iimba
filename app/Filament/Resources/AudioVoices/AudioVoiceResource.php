<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioVoices;

use App\Filament\Resources\AudioVoices\Pages\EditAudioVoice;
use App\Filament\Resources\AudioVoices\Pages\ListAudioVoices;
use App\Filament\Resources\AudioVoices\Schemas\AudioVoiceForm;
use App\Filament\Resources\AudioVoices\Tables\AudioVoicesTable;
use App\Models\AudioVoice;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class AudioVoiceResource extends Resource
{
    protected static ?string $model = AudioVoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSpeakerWave;

    protected static ?string $recordTitleAttribute = 'voice_id';

    protected static ?string $navigationLabel = 'Голоса';

    protected static ?string $modelLabel = 'голос';

    protected static ?string $pluralModelLabel = 'голоса';

    protected static ?int $navigationSort = 52;

    public static function form(Schema $schema): Schema
    {
        return AudioVoiceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AudioVoicesTable::configure($table);
    }

    /**
     * @return array<class-string, class-string>
     */
    public static function getRelations(): array
    {
        return [];
    }

    /**
     * Создание и удаление голосов из административной части недоступны:
     * перечень приносит синхронизация.
     *
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListAudioVoices::route('/'),
            'edit' => EditAudioVoice::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['voice_id', 'provider_name', 'name'];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\Chats;

use App\Filament\Resources\Chats\Pages\ListChats;
use App\Filament\Resources\Chats\Pages\ViewChat;
use App\Filament\Resources\Chats\Tables\ChatsTable;
use App\Models\Chat;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ChatResource extends Resource
{
    protected static ?string $model = Chat::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $navigationLabel = 'Чаты';

    protected static ?string $modelLabel = 'чат';

    protected static ?string $pluralModelLabel = 'чаты';

    protected static ?int $navigationSort = 35;

    /**
     * Чаты только читаются: форма редактирования разделу не нужна.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return ChatsTable::configure($table);
    }

    /**
     * Удалённый пользователем чат из административной части не исчезает:
     * по нему разбирают спорные списания.
     *
     * @return Builder<Chat>
     */
    public static function getEloquentQuery(): Builder
    {
        return Chat::query()->withoutGlobalScope(SoftDeletingScope::class);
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
            'index' => ListChats::route('/'),
            'view' => ViewChat::route('/{record}'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['title'];
    }
}

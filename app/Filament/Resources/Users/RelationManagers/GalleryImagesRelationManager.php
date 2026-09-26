<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\RelationManagers;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

use function Filament\get_authorization_response;

/**
 * Галерея редактора изображений в карточке пользователя. Только чтение:
 * ни загрузить, ни удалить картинку за пользователя администратор не может —
 * ни для разбора спора, ни для поддержки это не нужно. Вкладка закрыта
 * собственным правом и без него не видна вовсе.
 */
class GalleryImagesRelationManager extends RelationManager
{
    protected static string $relationship = 'media';

    protected static ?string $title = 'Галерея редактора';

    /**
     * Вкладку открывает своё право, а не право на карточку пользователя:
     * галерея — личные файлы пользователя.
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return get_authorization_response(
            action: 'viewGallery',
            model: $ownerRecord,
            shouldCheckPolicyExistence: false,
        )->allowed();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where(
                column: 'collection_name',
                operator: '=',
                value: User::GALLERY_COLLECTION,
            ))
            ->columns([
                ImageColumn::make('preview')
                    ->label('Превью')
                    ->square()
                    ->getStateUsing(fn (Media $record): string => $record->hasGeneratedConversion(User::GALLERY_PREVIEW_CONVERSION)
                        ? $record->getUrl(User::GALLERY_PREVIEW_CONVERSION)
                        : $record->getUrl()),

                TextColumn::make('name')
                    ->label('Имя файла')
                    ->wrap(),

                TextColumn::make('size')
                    ->label('Размер')
                    ->formatStateUsing(fn (Media $record): string => Number::fileSize($record->size)),

                // Состояние колонки считается само: свойства медиа приходят
                // массивом, и колонка по ним рисовала бы значение на каждый ключ.
                TextColumn::make('sides')
                    ->label('Стороны')
                    ->placeholder('—')
                    ->state(fn (Media $record): ?string => $this->sides($record)),

                TextColumn::make('created_at')
                    ->label('Загружена')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->defaultSort(column: 'created_at', direction: 'desc')
            ->headerActions([])
            ->recordActions([
                Action::make('open')->iconButton()->tooltip('Открыть файл')
                    ->label('Открыть файл')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Media $record): string => $record->getUrl())
                    ->openUrlInNewTab(),
            ])
            ->toolbarActions([]);
    }

    /**
     * Стороны хранимой картинки. Их нет у записи, файл которой средствами PHP
     * не прочитался: подписи тогда не будет.
     */
    private function sides(Media $media): ?string
    {
        $width = $media->getCustomProperty(User::GALLERY_WIDTH_PROPERTY);
        $height = $media->getCustomProperty(User::GALLERY_HEIGHT_PROPERTY);

        if (! is_int($width) || ! is_int($height)) {
            return null;
        }

        return sprintf('%d × %d', $width, $height);
    }
}

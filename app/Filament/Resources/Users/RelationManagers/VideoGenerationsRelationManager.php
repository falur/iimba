<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\RelationManagers;

use App\Enums\MediaGenerationStatus;
use App\Filament\Resources\VideoGenerations\VideoGenerationResource;
use App\Models\VideoGeneration;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Генерации видео аккаунта в его карточке. Только чтение: запустить генерацию
 * от имени пользователя и изменить чужую нельзя. Удалённые пользователем
 * генерации остаются видны — по ним разбирают списания.
 */
class VideoGenerationsRelationManager extends RelationManager
{
    protected static string $relationship = 'videoGenerations';

    protected static ?string $title = 'Генерации видео';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withoutGlobalScope(SoftDeletingScope::class))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Создана')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),

                TextColumn::make('videoModel.model_code')
                    ->label('Модель'),

                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->formatStateUsing(fn (VideoGeneration $record): string => $record->status->label())
                    ->color(fn (VideoGeneration $record): string => match ($record->status) {
                        MediaGenerationStatus::Succeeded => 'success',
                        MediaGenerationStatus::Queued, MediaGenerationStatus::Running => 'warning',
                        MediaGenerationStatus::Failed => 'danger',
                        MediaGenerationStatus::Cancelled => 'gray',
                    }),

                TextColumn::make('duration_seconds')
                    ->label('Длительность')
                    ->suffix(' с'),

                TextColumn::make('prompt')
                    ->label('Промпт')
                    ->limit(40)
                    ->wrap(),

                TextColumn::make('charged_amount')
                    ->label('Наша цена')
                    ->placeholder('—')
                    ->formatStateUsing(fn (VideoGeneration $record): string => $record->charged_amount === null
                        ? '—'
                        : Money::format($record->charged_amount)),
            ])
            ->defaultSort(column: 'created_at', direction: 'desc')
            ->headerActions([])
            ->recordActions([
                Action::make('open')->iconButton()->tooltip('Открыть')
                    ->label('Открыть')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (VideoGeneration $record): string => VideoGenerationResource::getUrl(name: 'view', parameters: ['record' => $record])),
            ]);
    }
}

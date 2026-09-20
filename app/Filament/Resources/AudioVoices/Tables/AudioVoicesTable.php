<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioVoices\Tables;

use App\Enums\AudioVoicePreviewState;
use App\Enums\AudioVoiceSource;
use App\Models\AudioVoice;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\Guard;

final class AudioVoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ToggleColumn::make('is_active')
                    ->label('Включён')
                    ->disabled(fn (AudioVoice $record, Guard $guard): bool => ! self::canUpdate(record: $record, guard: $guard))
                    ->tooltip(fn (AudioVoice $record): ?string => $record->isAvailableForNewRequests() || ! $record->is_active
                        ? null
                        : 'Голос включён, но недоступен: он снят с перечня или не принят провайдером.'),

                TextColumn::make('audioModel.model_code')
                    ->label('Модель')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('voice_id')
                    ->label('Идентификатор у провайдера')
                    ->searchable(),

                TextColumn::make('name')
                    ->label('Название')
                    ->placeholder('от провайдера')
                    ->formatStateUsing(fn (AudioVoice $record): string => $record->displayName()),

                TextColumn::make('language')
                    ->label('Язык')
                    ->placeholder('многоязычный')
                    ->formatStateUsing(fn (AudioVoice $record): string => $record->language === null
                        ? 'многоязычный'
                        : mb_strtoupper($record->language)),

                TextColumn::make('source')
                    ->label('Источник')
                    ->formatStateUsing(fn (AudioVoice $record): string => $record->source->label()),

                TextColumn::make('preview_state')
                    ->label('Образец')
                    ->badge()
                    ->formatStateUsing(fn (AudioVoice $record): string => $record->preview_state->label())
                    ->color(fn (AudioVoice $record): string => match ($record->preview_state) {
                        AudioVoicePreviewState::Ready => 'success',
                        AudioVoicePreviewState::Pending => 'warning',
                        AudioVoicePreviewState::Unsupported => 'danger',
                    }),

                TextColumn::make('preview_url')
                    ->label('Прослушать')
                    ->placeholder('—')
                    ->getStateUsing(fn (AudioVoice $record): ?string => $record->hasPreview() ? 'Открыть' : null)
                    ->url(fn (AudioVoice $record): ?string => $record->previewAudio()?->getUrl())
                    ->openUrlInNewTab(),
            ])
            ->filters([
                SelectFilter::make('audio_model_id')
                    ->label('Модель')
                    ->relationship(name: 'audioModel', titleAttribute: 'model_code')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('preview_state')
                    ->label('Образец')
                    ->options(fn (): array => array_reduce(
                        array: AudioVoicePreviewState::cases(),
                        callback: static function (array $options, AudioVoicePreviewState $state): array {
                            $options[$state->value] = $state->label();

                            return $options;
                        },
                        initial: [],
                    )),

                SelectFilter::make('source')
                    ->label('Источник перечня')
                    ->options(fn (): array => array_reduce(
                        array: AudioVoiceSource::cases(),
                        callback: static function (array $options, AudioVoiceSource $source): array {
                            $options[$source->value] = $source->label();

                            return $options;
                        },
                        initial: [],
                    )),

                TernaryFilter::make('is_active')
                    ->label('Активность')
                    ->placeholder('Все')
                    ->trueLabel('Только включённые')
                    ->falseLabel('Только выключенные'),
            ])
            ->defaultSort('sort_order')
            ->reorderable(column: 'sort_order')
            ->reorderRecordsTriggerAction(fn (Action $action, bool $isReordering): Action => $action->tooltip(
                $isReordering ? 'Сохранить порядок' : 'Изменить порядок',
            ))
            ->recordActions([
                EditAction::make()->icon('heroicon-o-pencil-square')->iconButton()->tooltip('Изменить'),
            ]);
    }

    /**
     * Переключатель в таблице сохраняет значение сам, без проверки правил
     * доступа, поэтому право на изменение проверяется здесь.
     */
    private static function canUpdate(AudioVoice $record, Guard $guard): bool
    {
        $administrator = $guard->user();

        return $administrator instanceof User && $administrator->can(abilities: 'update', arguments: $record);
    }
}

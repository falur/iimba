<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImageModels\Tables;

use App\Enums\ImageGenerationMode;
use App\Enums\ModelProviderStatus;
use App\Models\ImageModel;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\Guard;

final class ImageModelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ToggleColumn::make('is_active')
                    ->label('Включена')
                    ->disabled(fn (ImageModel $record, Guard $guard): bool => ! self::canUpdate(record: $record, guard: $guard))
                    ->tooltip(fn (ImageModel $record): ?string => $record->isAvailableForNewRequests() || ! $record->is_active
                        ? null
                        : 'Модель включена, но недоступна: она снята с перечня или недоступна у провайдера.'),

                TextColumn::make('model_code')
                    ->label('Код модели')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('markup_percent')
                    ->label('Наценка')
                    ->suffix('%')
                    ->placeholder('По умолчанию')
                    ->sortable(),

                TextColumn::make('provider')
                    ->label('Провайдер')
                    ->formatStateUsing(fn (ImageModel $record): string => $record->provider->label()),

                TextColumn::make('provider_status')
                    ->label('У провайдера')
                    ->badge()
                    ->formatStateUsing(fn (ImageModel $record): string => $record->provider_status->label())
                    ->color(fn (ImageModel $record): string => match ($record->provider_status) {
                        ModelProviderStatus::Available => 'success',
                        ModelProviderStatus::Deprecated => 'warning',
                        ModelProviderStatus::Missing, ModelProviderStatus::Unsupported => 'danger',
                    }),

                TextColumn::make('synced_at')
                    ->label('Синхронизация')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('не выполнялась')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('mode')
                    ->label('Режим')
                    ->options(fn (): array => array_reduce(
                        array: ImageGenerationMode::cases(),
                        callback: static function (array $options, ImageGenerationMode $mode): array {
                            $options[$mode->value] = $mode->label();

                            return $options;
                        },
                        initial: [],
                    )),

                SelectFilter::make('provider_status')
                    ->label('Состояние у провайдера')
                    ->options(fn (): array => array_reduce(
                        array: ModelProviderStatus::cases(),
                        callback: static function (array $options, ModelProviderStatus $status): array {
                            $options[$status->value] = $status->label();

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
     * доступа, поэтому право на изменение проверяется здесь: отключённый
     * переключатель не принимает и запрос в обход интерфейса.
     */
    private static function canUpdate(ImageModel $record, Guard $guard): bool
    {
        $administrator = $guard->user();

        return $administrator instanceof User && $administrator->can(abilities: 'update', arguments: $record);
    }
}

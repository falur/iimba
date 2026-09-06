<?php

declare(strict_types=1);

namespace App\Filament\Resources\ChatModels\Tables;

use App\Enums\ModelProviderStatus;
use App\Models\ChatModel;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\Guard;

class ChatModelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('model_code')
                    ->label('Код модели')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('provider')
                    ->label('Провайдер')
                    ->formatStateUsing(fn (ChatModel $record): string => $record->provider->label()),

                TextColumn::make('name')
                    ->label('Название для пользователя')
                    ->searchable()
                    ->getStateUsing(fn (ChatModel $record): string => $record->displayName()),

                TextColumn::make('input_price_per_million_tokens')
                    ->label('Входящие за 1M')
                    ->sortable()
                    ->formatStateUsing(fn (ChatModel $record): string => Money::format(
                        Money::fromThousandths($record->input_price_per_million_tokens),
                    )),

                TextColumn::make('output_price_per_million_tokens')
                    ->label('Исходящие за 1M')
                    ->sortable()
                    ->formatStateUsing(fn (ChatModel $record): string => Money::format(
                        Money::fromThousandths($record->output_price_per_million_tokens),
                    )),

                TextColumn::make('provider_status')
                    ->label('У провайдера')
                    ->badge()
                    ->formatStateUsing(fn (ChatModel $record): string => $record->provider_status->label())
                    ->color(fn (ChatModel $record): string => match ($record->provider_status) {
                        ModelProviderStatus::Available => 'success',
                        ModelProviderStatus::Deprecated => 'warning',
                        ModelProviderStatus::Missing, ModelProviderStatus::Unsupported => 'danger',
                    }),

                ToggleColumn::make('is_active')
                    ->label('Включена')
                    ->disabled(fn (ChatModel $record, Guard $guard): bool => ! self::canUpdate(record: $record, guard: $guard))
                    ->tooltip(fn (ChatModel $record): ?string => $record->isAvailableForNewRequests() || ! $record->is_active
                        ? null
                        : 'Модель включена, но недоступна: она снята с перечня или недоступна у провайдера.'),

                IconColumn::make('is_listed')
                    ->label('В перечне')
                    ->boolean(),

                TextColumn::make('synced_at')
                    ->label('Синхронизация')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('не выполнялась')
                    ->sortable(),
            ])
            ->filters([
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
            ->recordActions([
                EditAction::make(),
            ]);
    }

    /**
     * Переключатель в таблице сохраняет значение сам, без проверки правил
     * доступа, поэтому право на изменение проверяется здесь: отключённый
     * переключатель не принимает и запрос в обход интерфейса.
     */
    private static function canUpdate(ChatModel $record, Guard $guard): bool
    {
        $administrator = $guard->user();

        return $administrator instanceof User && $administrator->can(abilities: 'update', arguments: $record);
    }
}

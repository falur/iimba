<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImageModels\Tables;

use App\Enums\ImageGenerationMode;
use App\Enums\ModelProviderStatus;
use App\Models\ImageModel;
use App\Models\User;
use App\Support\ImagePriceRuleSummary;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\Guard;

class ImageModelsTable
{
    /**
     * Цена провайдера за единицу тарификации словами администратора.
     * Без неё генерацию посчитать нечем, и модель новых запросов не принимает.
     */
    private static function unitPrice(ImageModel $imageModel): string
    {
        $unitPrice = $imageModel->unitPrice();

        return $unitPrice === null ? 'не получена' : Money::format(Money::fromThousandths($unitPrice));
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('model_code')
                    ->label('Код модели')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('mode')
                    ->label('Режим')
                    ->badge()
                    ->formatStateUsing(fn (ImageModel $record): string => $record->mode->label()),

                TextColumn::make('name')
                    ->label('Название для пользователя')
                    ->searchable()
                    ->getStateUsing(fn (ImageModel $record): string => $record->displayName()),

                TextColumn::make('provider_billing_unit')
                    ->label('Единица провайдера')
                    ->getStateUsing(fn (ImageModel $record): string => $record->billingUnit() ?? 'не получена'),

                TextColumn::make('provider_unit_price')
                    ->label('Цена провайдера за единицу')
                    ->getStateUsing(fn (ImageModel $record): string => self::unitPrice($record)),

                TextColumn::make('price_rule')
                    ->label('Формула расчёта')
                    ->wrap()
                    ->getStateUsing(fn (ImageModel $record): string => ImagePriceRuleSummary::of($record)),

                TextColumn::make('provider_status')
                    ->label('У провайдера')
                    ->badge()
                    ->formatStateUsing(fn (ImageModel $record): string => $record->provider_status->label())
                    ->color(fn (ImageModel $record): string => match ($record->provider_status) {
                        ModelProviderStatus::Available => 'success',
                        ModelProviderStatus::Deprecated => 'warning',
                        ModelProviderStatus::Missing, ModelProviderStatus::Unsupported => 'danger',
                    }),

                ToggleColumn::make('is_active')
                    ->label('Включена')
                    ->disabled(fn (ImageModel $record, Guard $guard): bool => ! self::canUpdate(record: $record, guard: $guard))
                    ->tooltip(fn (ImageModel $record): ?string => $record->isAvailableForNewRequests() || ! $record->is_active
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
            ->recordActions([
                EditAction::make(),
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

<?php

declare(strict_types=1);

namespace App\Filament\Resources\ChatModels\Schemas;

use App\Models\ChatModel;
use App\Support\Money;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ChatModelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Данные провайдера')
                    ->description('Перезаписываются синхронизацией и здесь не редактируются.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('model_code')
                            ->label('Код модели')
                            ->disabled(),

                        TextInput::make('provider_name')
                            ->label('Название у провайдера')
                            ->disabled(),

                        TextInput::make('context_length')
                            ->label('Окно контекста, токенов')
                            ->disabled(),

                        TextInput::make('synced_at')
                            ->label('Последняя синхронизация')
                            ->formatStateUsing(fn (ChatModel $record): string => $record->synced_at?->format('d.m.Y H:i') ?? 'не выполнялась')
                            ->disabled(),

                        TextInput::make('input_price_per_million_tokens')
                            ->label('Цена входящих за 1M токенов')
                            ->formatStateUsing(fn (ChatModel $record): string => Money::format(
                                Money::fromThousandths($record->input_price_per_million_tokens),
                            ))
                            ->disabled(),

                        TextInput::make('output_price_per_million_tokens')
                            ->label('Цена исходящих за 1M токенов')
                            ->formatStateUsing(fn (ChatModel $record): string => Money::format(
                                Money::fromThousandths($record->output_price_per_million_tokens),
                            ))
                            ->disabled(),
                    ]),

                Section::make('Наши настройки')
                    ->description('Синхронизация эти поля не затрагивает.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('is_active')
                            ->label('Включена')
                            ->helperText('Выключенная модель в выборе пользователя не показывается.'),

                        TextInput::make('markup_percent')
                            ->label('Наценка, %')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(10000)
                            ->helperText('Пустое поле — действует наценка по умолчанию.'),

                        TextInput::make('name')
                            ->label('Название для пользователя')
                            ->maxLength(255)
                            ->helperText('Пустое поле — показывается название провайдера.'),

                        TextInput::make('sort_order')
                            ->label('Порядок показа')
                            ->numeric()
                            ->minValue(0)
                            ->required(),

                        Textarea::make('description')
                            ->label('Описание для пользователя')
                            ->rows(3)
                            ->columnSpanFull()
                            ->helperText('Пустое поле — показывается описание провайдера.'),
                    ]),
            ]);
    }
}

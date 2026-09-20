<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioVoices\Schemas;

use App\Models\AudioVoice;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class AudioVoiceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Данные провайдера')
                    ->description('Перезаписываются синхронизацией и здесь не редактируются.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('id')->label('ID')->disabled(),

                        TextInput::make('audioModel.model_code')
                            ->label('Модель')
                            ->formatStateUsing(fn (AudioVoice $record): string => $record->audioModel->model_code)
                            ->disabled(),

                        TextInput::make('voice_id')
                            ->label('Идентификатор у провайдера')
                            ->disabled(),

                        TextInput::make('provider_name')
                            ->label('Название у провайдера')
                            ->disabled(),

                        TextInput::make('language')
                            ->label('Язык')
                            ->formatStateUsing(fn (AudioVoice $record): string => $record->language ?? 'многоязычный')
                            ->disabled(),

                        TextInput::make('source')
                            ->label('Источник перечня')
                            ->formatStateUsing(fn (AudioVoice $record): string => $record->source->label())
                            ->disabled(),

                        TextInput::make('preview_state')
                            ->label('Образец звучания')
                            ->formatStateUsing(fn (AudioVoice $record): string => $record->preview_state->label())
                            ->disabled(),

                        Toggle::make('is_listed')->label('В перечне')->disabled(),

                        TextInput::make('synced_at')
                            ->label('Последняя синхронизация')
                            ->formatStateUsing(fn (AudioVoice $record): string => $record->synced_at?->format('d.m.Y H:i') ?? 'не выполнялась')
                            ->disabled(),
                    ]),

                Section::make('Наши настройки')
                    ->description('Синхронизация эти поля не затрагивает.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('is_active')
                            ->label('Включён')
                            ->helperText('Выключенный голос в выборе пользователя не показывается.'),

                        TextInput::make('sort_order')
                            ->label('Порядок показа')
                            ->numeric()
                            ->minValue(0)
                            ->required(),

                        TextInput::make('name')
                            ->label('Название для пользователя')
                            ->maxLength(255)
                            ->columnSpanFull()
                            ->helperText('Пустое поле — показывается название провайдера.'),
                    ]),
            ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioModels\Schemas;

use App\Enums\MediaSourceFileField;
use App\Models\AudioModel;
use App\Support\AudioPriceRuleSummary;
use App\Support\Money;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class AudioModelForm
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
                        TextInput::make('provider')->label('Провайдер')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->provider->label())->disabled(),
                        TextInput::make('provider_status')->label('Состояние у провайдера')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->provider_status->label())->disabled(),
                        Toggle::make('is_listed')->label('В перечне')->disabled(),
                        Textarea::make('provider_description')->label('Описание провайдера')->columnSpanFull()->disabled(),

                        TextInput::make('model_code')
                            ->label('Код модели')
                            ->disabled(),

                        TextInput::make('provider_name')
                            ->label('Название у провайдера')
                            ->disabled(),

                        TextInput::make('kind')
                            ->label('Вид')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->kind->label())
                            ->disabled(),

                        TextInput::make('provider_billing_unit')
                            ->label('Единица тарификации у провайдера')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->billingUnit() ?? 'не получена')
                            ->disabled(),

                        TextInput::make('provider_unit_price')
                            ->label('Цена провайдера за единицу')
                            ->formatStateUsing(fn (AudioModel $record): string => self::unitPrice($record))
                            ->disabled(),

                        TextInput::make('prompt_field')
                            ->label('Поле основного текста')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->prompt_field ?? '—')
                            ->disabled(),

                        Toggle::make('requires_prompt')
                            ->label('Основной текст обязателен')
                            ->helperText('Объявлено перечнем приложения: без текста модель отвечает своим примером.')
                            ->disabled(),

                        TextInput::make('source_file_field')
                            ->label('Поле исходной записи')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->source_file_field instanceof MediaSourceFileField
                                ? $record->source_file_field->value
                                : '—')
                            ->disabled(),

                        TextInput::make('lyrics_field')
                            ->label('Поле текста песни')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->lyrics_field ?? '—')
                            ->disabled(),

                        Toggle::make('requires_lyrics')
                            ->label('Текст песни обязателен')
                            ->helperText('Объявлено перечнем приложения: без текста песни модель отвечает отказом.')
                            ->disabled(),

                        TextInput::make('voice_field')
                            ->label('Поле голоса')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->voice_field ?? '—')
                            ->disabled(),

                        TextInput::make('duration_source')
                            ->label('Источник длительности')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->duration_source->label())
                            ->disabled(),

                        TextInput::make('duration_field')
                            ->label('Поле длительности')
                            ->formatStateUsing(fn (AudioModel $record): string => self::durationField($record))
                            ->disabled(),

                        TextInput::make('duration_range')
                            ->label('Границы длительности')
                            ->formatStateUsing(fn (AudioModel $record): string => self::durationRange($record))
                            ->disabled(),

                        TextInput::make('max_prompt_characters')
                            ->label('Предел длины текста')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->max_prompt_characters === null
                                ? 'не объявлен'
                                : $record->max_prompt_characters.' знаков')
                            ->disabled(),

                        Textarea::make('price_rule')
                            ->label('Формула количества единиц')
                            ->formatStateUsing(fn (AudioModel $record): string => AudioPriceRuleSummary::of($record))
                            ->rows(5)
                            ->columnSpanFull()
                            ->disabled(),

                        TextInput::make('synced_at')
                            ->label('Последняя синхронизация')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->synced_at?->format('d.m.Y H:i') ?? 'не выполнялась')
                            ->disabled(),

                        TextInput::make('voices_count')
                            ->label('Голосов в справочнике')
                            ->formatStateUsing(fn (AudioModel $record): int => $record->voices()->count())
                            ->disabled(),
                    ]),

                Section::make('Технические данные')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('provider_unit_price_raw')->label('Цена за единицу, тысячные доли копейки')
                            ->formatStateUsing(fn (AudioModel $record): ?int => $record->provider_unit_price)->disabled(),
                        TextInput::make('created_at')->label('Создана')
                            ->formatStateUsing(fn (AudioModel $record): ?string => $record->created_at?->format('d.m.Y H:i'))
                            ->disabled(),
                        TextInput::make('updated_at')->label('Обновлена')
                            ->formatStateUsing(fn (AudioModel $record): ?string => $record->updated_at?->format('d.m.Y H:i'))
                            ->disabled(),
                        Textarea::make('price_rule_details')->label('Полное правило расчёта (JSON)')
                            ->formatStateUsing(fn (AudioModel $record): string => $record->price_rule?->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?? 'нет')
                            ->rows(8)->columnSpanFull()->disabled(),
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

    /**
     * Цена провайдера за единицу тарификации словами администратора.
     * Без неё генерацию посчитать нечем, и модель новых запросов не принимает.
     */
    private static function unitPrice(AudioModel $record): string
    {
        $unitPrice = $record->unitPrice();

        return $unitPrice === null ? 'не получена' : Money::format(Money::fromThousandths($unitPrice));
    }

    /**
     * Поле длительности вместе с единицей, в которой модель его принимает.
     */
    private static function durationField(AudioModel $record): string
    {
        if ($record->duration_field === null) {
            return '—';
        }

        return $record->duration_unit === null
            ? $record->duration_field
            : $record->duration_field.' ('.$record->duration_unit->value.')';
    }

    /**
     * Границы длительности в секундах.
     */
    private static function durationRange(AudioModel $record): string
    {
        if (! $record->offersDuration()) {
            return 'длительность не выбирается';
        }

        return sprintf('от %d до %d с', (int) $record->duration_min, (int) $record->duration_max);
    }
}

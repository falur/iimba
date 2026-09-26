<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImageModels\Schemas;

use App\Data\Image\ImageModelParameterData;
use App\Enums\MediaSourceFileField;
use App\Models\ImageModel;
use App\Support\ImagePriceRuleSummary;
use App\Support\Money;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class ImageModelForm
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
                            ->formatStateUsing(fn (ImageModel $record): string => $record->provider->label())->disabled(),
                        TextInput::make('provider_status')->label('Состояние у провайдера')
                            ->formatStateUsing(fn (ImageModel $record): string => $record->provider_status->label())->disabled(),
                        Toggle::make('is_listed')->label('В перечне')->disabled(),
                        Textarea::make('provider_description')->label('Описание провайдера')->columnSpanFull()->disabled(),

                        TextInput::make('model_code')
                            ->label('Код модели')
                            ->disabled(),

                        TextInput::make('provider_name')
                            ->label('Название у провайдера')
                            ->disabled(),

                        TextInput::make('mode')
                            ->label('Режим работы')
                            ->formatStateUsing(fn (ImageModel $record): string => $record->mode->label())
                            ->disabled(),

                        TextInput::make('provider_billing_unit')
                            ->label('Единица тарификации у провайдера')
                            ->formatStateUsing(fn (ImageModel $record): string => $record->billingUnit() ?? 'не получена')
                            ->disabled(),

                        TextInput::make('provider_unit_price')
                            ->label('Цена провайдера за единицу')
                            ->formatStateUsing(fn (ImageModel $record): string => self::unitPrice($record))
                            ->disabled(),

                        TextInput::make('source_image_field')
                            ->label('Поле исходного изображения')
                            ->formatStateUsing(fn (ImageModel $record): string => $record->source_image_field instanceof MediaSourceFileField ? $record->source_image_field->value : '—')
                            ->disabled(),

                        Textarea::make('price_rule')
                            ->label('Формула количества единиц')
                            ->formatStateUsing(fn (ImageModel $record): string => ImagePriceRuleSummary::of($record))
                            ->rows(3)
                            ->columnSpanFull()
                            ->disabled(),

                        TextInput::make('max_images')
                            ->label('Изображений за генерацию')
                            ->disabled(),

                        TextInput::make('synced_at')
                            ->label('Последняя синхронизация')
                            ->formatStateUsing(fn (ImageModel $record): string => $record->synced_at?->format('d.m.Y H:i') ?? 'не выполнялась')
                            ->disabled(),

                        Textarea::make('parameters')
                            ->label('Параметры генерации')
                            ->formatStateUsing(fn (ImageModel $record): string => self::parametersSummary($record))
                            ->rows(3)
                            ->columnSpanFull()
                            ->disabled(),
                    ]),

                Section::make('Технические данные')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('provider_unit_price_raw')->label('Цена за единицу, тысячные доли копейки')
                            ->formatStateUsing(fn (ImageModel $record): ?int => $record->provider_unit_price)->disabled(),
                        TextInput::make('created_at')->label('Создана')
                            ->formatStateUsing(fn (ImageModel $record): ?string => $record->created_at?->format('d.m.Y H:i'))
                            ->disabled(),
                        TextInput::make('updated_at')->label('Обновлена')
                            ->formatStateUsing(fn (ImageModel $record): ?string => $record->updated_at?->format('d.m.Y H:i'))
                            ->disabled(),
                        Textarea::make('size_limits')->label('Ограничения размера (JSON)')
                            ->formatStateUsing(fn (ImageModel $record): string => $record->size_limits?->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?? 'нет')
                            ->rows(10)->disabled(),
                        Textarea::make('price_rule_details')->label('Полное правило расчёта (JSON)')
                            ->formatStateUsing(fn (ImageModel $record): string => $record->price_rule?->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?? 'нет')
                            ->rows(12)->columnSpanFull()->disabled(),
                        Textarea::make('parameters_details')->label('Полные параметры (JSON)')
                            ->formatStateUsing(fn (ImageModel $record): string => $record->parameters->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))
                            ->rows(10)->columnSpanFull()->disabled(),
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
    private static function unitPrice(ImageModel $record): string
    {
        $unitPrice = $record->unitPrice();

        return $unitPrice === null ? 'не получена' : Money::format(Money::fromThousandths($unitPrice));
    }

    /**
     * Параметры генерации с их допустимыми значениями одной сводкой:
     * администратор видит, что импортировала синхронизация.
     */
    private static function parametersSummary(ImageModel $record): string
    {
        $lines = [];

        foreach ($record->parameters as $parameter) {
            $lines[] = self::parameterLine($parameter);
        }

        return $lines === [] ? 'параметров нет' : implode(separator: PHP_EOL, array: $lines);
    }

    private static function parameterLine(ImageModelParameterData $parameter): string
    {
        return sprintf('%s: %s', $parameter->name->label(), implode(separator: ', ', array: $parameter->values));
    }
}

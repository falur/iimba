<?php

declare(strict_types=1);

namespace App\Filament\Resources\VideoGenerations\Schemas;

use App\Enums\BalanceOperationType;
use App\Filament\Resources\BalanceOperations\BalanceOperationResource;
use App\Models\BalanceOperation;
use App\Models\VideoGeneration;
use App\Support\MediaPricing;
use App\Support\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class VideoGenerationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Генерация')->columnSpanFull()
                ->columns(3)
                ->schema([
                    TextEntry::make('id')->label('ID генерации'),
                    TextEntry::make('user_id')->label('ID пользователя'),
                    TextEntry::make('video_model_id')->label('ID модели'),
                    TextEntry::make('provider_request_id')->label('ID запроса провайдера')->placeholder('нет')->copyable(),
                    TextEntry::make('videoModel.provider')->label('Провайдер')
                        ->formatStateUsing(fn (VideoGeneration $record): string => $record->videoModel->provider->label()),
                    TextEntry::make('user.email')->label('Пользователь'),

                    TextEntry::make('videoModel.model_code')->label('Модель'),

                    TextEntry::make('mode')
                        ->label('Режим')
                        ->formatStateUsing(fn (VideoGeneration $record): string => $record->mode->label()),

                    TextEntry::make('status')
                        ->label('Статус')
                        ->badge()
                        ->formatStateUsing(fn (VideoGeneration $record): string => $record->status->label()),

                    TextEntry::make('duration_seconds')->label('Длительность, с'),

                    TextEntry::make('failure_reason')
                        ->label('Причина отказа')
                        ->placeholder('нет')
                        ->formatStateUsing(fn (VideoGeneration $record): string => $record->failure_reason?->label() ?? 'нет'),

                    TextEntry::make('created_at')->label('Создана')->dateTime('d.m.Y H:i'),

                    TextEntry::make('started_at')->label('Начата')->dateTime('d.m.Y H:i:s')->placeholder('не начата'),
                    TextEntry::make('updated_at')->label('Обновлена')->dateTime('d.m.Y H:i:s'),

                    TextEntry::make('finished_at')
                        ->label('Завершена')
                        ->dateTime('d.m.Y H:i')
                        ->placeholder('не завершена'),

                    TextEntry::make('deleted_at')
                        ->label('Удалена пользователем')
                        ->dateTime('d.m.Y H:i')
                        ->placeholder('нет'),

                    TextEntry::make('prompt')
                        ->label('Промпт')
                        ->columnSpanFull()
                        ->prose(),

                    TextEntry::make('parameters')
                        ->label('Параметры')
                        ->columnSpanFull()
                        ->placeholder('нет')
                        ->formatStateUsing(fn (VideoGeneration $record): string => self::parameters($record)),
                ]),

            Section::make('Деньги')->columnSpanFull()
                ->columns(4)
                ->schema([
                    TextEntry::make('markup_percent')->label('Наценка, %'),

                    TextEntry::make('held_amount')
                        ->label('Удержано')
                        ->formatStateUsing(fn (VideoGeneration $record): string => Money::format($record->held_amount)),

                    TextEntry::make('provider_cost')
                        ->label('Себестоимость')
                        ->placeholder('—')
                        ->formatStateUsing(fn (VideoGeneration $record): string => $record->provider_cost === null
                            ? '—'
                            : Money::format($record->provider_cost)),

                    TextEntry::make('provider_actual_cost')
                        ->label('Факт провайдера')
                        ->placeholder('—')
                        ->formatStateUsing(fn (VideoGeneration $record): string => $record->provider_actual_cost === null
                            ? '—'
                            : Money::format($record->provider_actual_cost)),

                    TextEntry::make('charged_amount')
                        ->label('Наша цена')
                        ->placeholder('—')
                        ->formatStateUsing(fn (VideoGeneration $record): string => $record->charged_amount === null
                            ? '—'
                            : Money::format($record->charged_amount)),

                    TextEntry::make('difference')
                        ->label('Расхождение')
                        ->placeholder('—')
                        ->getStateUsing(fn (VideoGeneration $record): string => self::difference($record)),

                    TextEntry::make('reconciled_at')
                        ->label('Сверена')
                        ->dateTime('d.m.Y H:i')
                        ->placeholder('не сверена'),

                    TextEntry::make('charge_link')
                        ->label('Списание')
                        ->placeholder('—')
                        ->getStateUsing(fn (VideoGeneration $record): ?string => self::chargeOf($record) instanceof BalanceOperation
                            ? 'Открыть в журнале'
                            : null)
                        ->url(fn (VideoGeneration $record): ?string => self::chargeUrl($record)),
                ]),

            Section::make('Файлы')->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextEntry::make('source')
                        ->label('Исходный файл')
                        ->placeholder('нет')
                        ->getStateUsing(fn (VideoGeneration $record): ?string => $record->sourceFile() === null ? null : 'Открыть')
                        ->url(fn (VideoGeneration $record): ?string => $record->sourceFile()?->getUrl()),

                    TextEntry::make('result')
                        ->label('Результат')
                        ->placeholder('нет')
                        ->getStateUsing(fn (VideoGeneration $record): ?string => $record->resultVideo() === null ? null : 'Открыть')
                        ->url(fn (VideoGeneration $record): ?string => $record->resultVideo()?->getUrl()),
                ]),
        ]);
    }

    /**
     * Расхождение нашего списания с фактическим счётом провайдера со знаком:
     * плюс — списали меньше факта, минус — больше. Несверенная генерация
     * и генерация без списания расхождения не имеют.
     */
    private static function difference(VideoGeneration $record): string
    {
        if ($record->provider_actual_cost === null || $record->charged_amount === null) {
            return '—';
        }

        $difference = MediaPricing::reconciliationDifference(
            providerActualCost: $record->provider_actual_cost,
            markupPercent: $record->markup_percent,
            chargedAmount: $record->charged_amount,
        );

        return ($difference > 0 ? '+' : '').Money::format($difference);
    }

    /**
     * Выбранные значения параметров одной строкой.
     */
    private static function parameters(VideoGeneration $record): string
    {
        $values = [];

        foreach ($record->parameters as $parameter) {
            $values[] = sprintf('%s: %s', $parameter->name->label(), $parameter->value);
        }

        return $values === [] ? 'нет' : implode(separator: ', ', array: $values);
    }

    /**
     * Списание, сделанное за эту генерацию.
     */
    private static function chargeOf(VideoGeneration $generation): ?BalanceOperation
    {
        $charge = BalanceOperation::query()
            ->where(column: 'type', operator: '=', value: BalanceOperationType::Charge)
            ->where(column: 'subject_type', operator: '=', value: $generation->getMorphClass())
            ->where(column: 'subject_id', operator: '=', value: $generation->id)
            ->first();

        return $charge instanceof BalanceOperation ? $charge : null;
    }

    /**
     * Журнал операций, отфильтрованный до пользователя этого списания.
     */
    private static function chargeUrl(VideoGeneration $generation): ?string
    {
        $charge = self::chargeOf($generation);

        if (! $charge instanceof BalanceOperation) {
            return null;
        }

        return BalanceOperationResource::getUrl(name: 'index', parameters: [
            'tableFilters' => [
                'user_id' => ['value' => $charge->user_id],
                'type' => ['value' => BalanceOperationType::Charge->value],
            ],
        ]);
    }
}

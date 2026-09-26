<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioGenerations\Schemas;

use App\Data\Audio\AudioTrackLinkData;
use App\Enums\AudioRangeForm;
use App\Enums\BalanceOperationType;
use App\Filament\Resources\BalanceOperations\BalanceOperationResource;
use App\Models\AudioGeneration;
use App\Models\BalanceOperation;
use App\Support\MediaPricing;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class AudioGenerationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Генерация')->columnSpanFull()
                ->columns(3)
                ->schema([
                    TextEntry::make('id')->label('ID генерации'),
                    TextEntry::make('user_id')->label('ID пользователя'),
                    TextEntry::make('audio_model_id')->label('ID модели'),
                    TextEntry::make('provider_request_id')->label('ID запроса провайдера')->placeholder('нет')->copyable(),
                    TextEntry::make('audioModel.provider')->label('Провайдер')
                        ->formatStateUsing(fn (AudioGeneration $record): string => $record->audioModel->provider->label()),
                    TextEntry::make('user.email')->label('Пользователь'),

                    TextEntry::make('audioModel.model_code')->label('Модель'),

                    TextEntry::make('kind')
                        ->label('Вид')
                        ->formatStateUsing(fn (AudioGeneration $record): string => $record->kind->label()),

                    TextEntry::make('operation')
                        ->label('Операция')
                        ->placeholder('нет')
                        ->getStateUsing(fn (AudioGeneration $record): ?string => $record->audioModel->operation?->label()),

                    TextEntry::make('status')
                        ->label('Статус')
                        ->badge()
                        ->formatStateUsing(fn (AudioGeneration $record): string => $record->status->label()),

                    TextEntry::make('voice')
                        ->label('Голос')
                        ->placeholder('нет')
                        ->getStateUsing(fn (AudioGeneration $record): ?string => $record->audioVoice?->displayName()),

                    TextEntry::make('duration_seconds')
                        ->label('Длительность, с')
                        ->placeholder('не задавалась'),

                    TextEntry::make('range')
                        ->label('Достройка или участок, с')
                        ->placeholder('нет')
                        ->getStateUsing(fn (AudioGeneration $record): ?string => self::rangeOf($record)),

                    TextEntry::make('prompt_characters')->label('Оплачиваемых знаков'),

                    TextEntry::make('failure_reason')
                        ->label('Причина отказа')
                        ->placeholder('нет')
                        ->formatStateUsing(fn (AudioGeneration $record): string => $record->failure_reason?->label() ?? 'нет'),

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
                        ->label('Текст')
                        ->columnSpanFull()
                        ->placeholder('нет')
                        ->prose(),

                    TextEntry::make('lyrics')
                        ->label('Текст песни')
                        ->columnSpanFull()
                        ->placeholder('нет')
                        ->prose(),

                    TextEntry::make('transcript')
                        ->label('Текст из записи')
                        ->columnSpanFull()
                        ->placeholder('нет')
                        ->copyable()
                        ->prose(),
                ]),

            Section::make('Деньги')->columnSpanFull()
                ->columns(4)
                ->schema([
                    TextEntry::make('markup_percent')->label('Наценка, %'),

                    TextEntry::make('held_amount')
                        ->label('Удержано')
                        ->formatStateUsing(fn (AudioGeneration $record): string => Money::format($record->held_amount)),

                    TextEntry::make('provider_cost')
                        ->label('Себестоимость')
                        ->placeholder('—')
                        ->formatStateUsing(fn (AudioGeneration $record): string => $record->provider_cost === null
                            ? '—'
                            : Money::format($record->provider_cost)),

                    TextEntry::make('provider_actual_cost')
                        ->label('Факт провайдера')
                        ->placeholder('—')
                        ->formatStateUsing(fn (AudioGeneration $record): string => $record->provider_actual_cost === null
                            ? '—'
                            : Money::format($record->provider_actual_cost)),

                    TextEntry::make('charged_amount')
                        ->label('Наша цена')
                        ->placeholder('—')
                        ->formatStateUsing(fn (AudioGeneration $record): string => $record->charged_amount === null
                            ? '—'
                            : Money::format($record->charged_amount)),

                    TextEntry::make('difference')
                        ->label('Расхождение')
                        ->placeholder('—')
                        ->getStateUsing(fn (AudioGeneration $record): string => self::difference($record)),

                    TextEntry::make('reconciled_at')
                        ->label('Сверена')
                        ->dateTime('d.m.Y H:i')
                        ->placeholder('не сверена'),

                    TextEntry::make('charge_link')
                        ->label('Списание')
                        ->placeholder('—')
                        ->getStateUsing(fn (AudioGeneration $record): ?string => self::chargeOf($record) instanceof BalanceOperation
                            ? 'Открыть в журнале'
                            : null)
                        ->url(fn (AudioGeneration $record): ?string => self::chargeUrl($record)),
                ]),

            Section::make('Файлы')->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextEntry::make('result')
                        ->label('Результат')
                        ->placeholder('нет')
                        ->getStateUsing(fn (AudioGeneration $record): ?string => $record->resultAudio() === null ? null : 'Открыть')
                        ->url(fn (AudioGeneration $record): ?string => $record->resultAudio()?->getUrl()),

                    TextEntry::make('source')
                        ->label('Исходный файл')
                        ->placeholder('нет')
                        ->getStateUsing(fn (AudioGeneration $record): ?string => $record->sourceAudio() === null ? null : 'Открыть')
                        ->url(fn (AudioGeneration $record): ?string => $record->sourceAudio()?->getUrl()),

                    TextEntry::make('source_generation_id')
                        ->label('Исходная генерация')
                        ->placeholder('загружен файл'),

                    RepeatableEntry::make('tracks')
                        ->label('Дорожки')
                        ->columnSpanFull()
                        ->placeholder('нет')
                        ->getStateUsing(fn (AudioGeneration $record): array => self::tracksOf($record))
                        ->schema([
                            TextEntry::make('name')->label('Дорожка'),

                            TextEntry::make('url')
                                ->label('Файл')
                                ->formatStateUsing(fn (): string => 'Открыть')
                                ->url(fn (mixed $state): string => is_string($state) ? $state : '#'),
                        ]),
                ]),
        ]);
    }

    /**
     * Пара чисел операции словами: достройка к записи или переделанный
     * участок. Каждое число названо своим именем — у пары, в которой задана
     * только одна половина, два прочерка подряд читались бы опечаткой.
     * Генерации без пары показывают прочерк.
     */
    private static function rangeOf(AudioGeneration $record): ?string
    {
        $rangeForm = $record->audioModel->rangeForm();

        if (! $rangeForm instanceof AudioRangeForm || ($record->range_start_seconds === null && $record->range_end_seconds === null)) {
            return null;
        }

        $halves = [];

        if ($record->range_start_seconds !== null) {
            $halves[] = sprintf('%s: %d', $rangeForm->startName(), $record->range_start_seconds);
        }

        if ($record->range_end_seconds !== null) {
            $halves[] = sprintf('%s: %d', $rangeForm->endName(), $record->range_end_seconds);
        }

        return implode(separator: ', ', array: $halves);
    }

    /**
     * Дорожки разделённой записи: имя и адрес файла у каждой.
     *
     * @return array<int, AudioTrackLinkData>
     */
    private static function tracksOf(AudioGeneration $record): array
    {
        $tracks = [];

        foreach ($record->resultTracks() as $track) {
            $tracks[] = new AudioTrackLinkData(name: $track->name, url: $track->getUrl());
        }

        return $tracks;
    }

    /**
     * Расхождение нашего списания с фактическим счётом провайдера со знаком:
     * плюс — списали меньше факта, минус — больше. Несверенная генерация
     * и генерация без списания расхождения не имеют.
     */
    private static function difference(AudioGeneration $record): string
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
     * Списание, сделанное за эту генерацию.
     */
    private static function chargeOf(AudioGeneration $generation): ?BalanceOperation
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
    private static function chargeUrl(AudioGeneration $generation): ?string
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

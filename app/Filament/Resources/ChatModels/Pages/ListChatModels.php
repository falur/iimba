<?php

declare(strict_types=1);

namespace App\Filament\Resources\ChatModels\Pages;

use App\Actions\Chat\SyncChatModels;
use App\Filament\Resources\ChatModels\ChatModelResource;
use App\Models\ChatModel;
use App\Models\User;
use App\Support\ApplicationSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Auth\Guard;

class ListChatModels extends ListRecords
{
    protected static string $resource = ChatModelResource::class;

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncCatalog')
                ->label('Синхронизировать каталог')
                ->icon('heroicon-o-arrow-path')
                ->authorize(fn (Guard $guard): bool => self::canManageCatalog($guard))
                ->action(function (SyncChatModels $syncChatModels): void {
                    $result = $syncChatModels->handle();

                    if (! $result->isProviderAvailable) {
                        Notification::make()
                            ->title('Провайдер недоступен')
                            ->body('Каталог оставлен на прежних данных. Попробуйте позже.')
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Каталог синхронизирован')
                        ->body(sprintf(
                            'Создано: %d, обновлено: %d, недоступно у провайдера: %d, снято с перечня: %d.',
                            $result->created,
                            $result->updated,
                            $result->missing,
                            $result->unlisted,
                        ))
                        ->success()
                        ->send();
                }),

            Action::make('defaultMarkup')
                ->label('Наценка по умолчанию')
                ->icon('heroicon-o-receipt-percent')
                ->authorize(fn (Guard $guard): bool => self::canManageCatalog($guard))
                ->fillForm(fn (ApplicationSettings $settings): array => [
                    'default_markup_percent' => $settings->defaultMarkupPercent(),
                ])
                ->schema([
                    TextInput::make('default_markup_percent')
                        ->label('Наценка, %')
                        ->numeric()
                        ->required()
                        ->minValue(0)
                        ->maxValue(10000)
                        ->helperText('Действует на модели без собственного переопределения.'),
                ])
                ->action(function (array $data, ApplicationSettings $settings): void {
                    $percent = $data['default_markup_percent'] ?? null;

                    if (! is_numeric($percent)) {
                        return;
                    }

                    $settings->storeDefaultMarkupPercent((int) $percent);

                    Notification::make()
                        ->title('Наценка по умолчанию сохранена')
                        ->body('Она действует на операции, начатые после изменения.')
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * Синхронизация и наценка по умолчанию закрыты правом изменения каталога.
     */
    private static function canManageCatalog(Guard $guard): bool
    {
        $administrator = $guard->user();

        return $administrator instanceof User
            && $administrator->can(abilities: 'manageCatalog', arguments: ChatModel::class);
    }
}

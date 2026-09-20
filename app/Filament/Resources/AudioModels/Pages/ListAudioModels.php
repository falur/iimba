<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioModels\Pages;

use App\Actions\Audio\SyncAudioModels;
use App\Filament\Resources\AudioModels\AudioModelResource;
use App\Models\AudioModel;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Auth\Guard;

class ListAudioModels extends ListRecords
{
    protected static string $resource = AudioModelResource::class;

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
                ->action(function (SyncAudioModels $syncAudioModels): void {
                    $result = $syncAudioModels->handle();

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
                            'Создано: %d, обновлено: %d, недоступно у провайдера: %d, не поддерживается: %d, снято с перечня: %d. Голосов заведено: %d, снято с перечня: %d.',
                            $result->created,
                            $result->updated,
                            $result->missing,
                            $result->unsupported,
                            $result->unlisted,
                            $result->voicesCreated,
                            $result->voicesUnlisted,
                        ))
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * Запуск синхронизации закрыт правом изменения каталога.
     */
    private static function canManageCatalog(Guard $guard): bool
    {
        $administrator = $guard->user();

        return $administrator instanceof User
            && $administrator->can(abilities: 'manageCatalog', arguments: AudioModel::class);
    }
}

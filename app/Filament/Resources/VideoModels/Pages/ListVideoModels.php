<?php

declare(strict_types=1);

namespace App\Filament\Resources\VideoModels\Pages;

use App\Actions\Video\SyncVideoModels;
use App\Filament\Resources\VideoModels\VideoModelResource;
use App\Models\User;
use App\Models\VideoModel;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Auth\Guard;

class ListVideoModels extends ListRecords
{
    protected static string $resource = VideoModelResource::class;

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
                ->action(function (SyncVideoModels $syncVideoModels): void {
                    $result = $syncVideoModels->handle();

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
                            'Создано: %d, обновлено: %d, недоступно у провайдера: %d, не поддерживается: %d, снято с перечня: %d.',
                            $result->created,
                            $result->updated,
                            $result->missing,
                            $result->unsupported,
                            $result->unlisted,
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
            && $administrator->can(abilities: 'manageCatalog', arguments: VideoModel::class);
    }
}

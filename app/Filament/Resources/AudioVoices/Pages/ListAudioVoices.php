<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioVoices\Pages;

use App\Actions\Audio\GenerateAudioVoicePreviews;
use App\Filament\Resources\AudioVoices\AudioVoiceResource;
use App\Models\AudioModel;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Auth\Guard;

class ListAudioVoices extends ListRecords
{
    protected static string $resource = AudioVoiceResource::class;

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('capturePreviews')
                ->label('Снять образцы')
                ->icon('heroicon-o-microphone')
                ->authorize(fn (Guard $guard): bool => self::canManageCatalog($guard))
                ->action(function (GenerateAudioVoicePreviews $generateAudioVoicePreviews): void {
                    $result = $generateAudioVoicePreviews->handle();

                    Notification::make()
                        ->title('Образцы сняты')
                        ->body(sprintf(
                            'Готово: %d, не поддерживается: %d, отложено: %d.',
                            $result->ready,
                            $result->unsupported,
                            $result->skipped,
                        ))
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * Съёмка образцов закрыта тем же правом, что и синхронизация каталога:
     * образцы — часть его наполнения.
     */
    private static function canManageCatalog(Guard $guard): bool
    {
        $administrator = $guard->user();

        return $administrator instanceof User
            && $administrator->can(abilities: 'manageCatalog', arguments: AudioModel::class);
    }
}

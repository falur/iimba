<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioVoices\Pages;

use App\Filament\Resources\AudioVoices\AudioVoiceResource;
use Filament\Resources\Pages\EditRecord;

class EditAudioVoice extends EditRecord
{
    protected static string $resource = AudioVoiceResource::class;

    /**
     * Удаление голоса недоступно: на нём остаются генерации.
     *
     * @return array<int, never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}

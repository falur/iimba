<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioGenerations\Pages;

use App\Filament\Resources\AudioGenerations\AudioGenerationResource;
use Filament\Resources\Pages\ListRecords;

class ListAudioGenerations extends ListRecords
{
    protected static string $resource = AudioGenerationResource::class;

    /**
     * Запуск генерации от имени пользователя недоступен: создавать нечего.
     *
     * @return array<int, never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}

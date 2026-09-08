<?php

declare(strict_types=1);

namespace App\Filament\Resources\VideoGenerations\Pages;

use App\Filament\Resources\VideoGenerations\VideoGenerationResource;
use Filament\Resources\Pages\ListRecords;

class ListVideoGenerations extends ListRecords
{
    protected static string $resource = VideoGenerationResource::class;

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

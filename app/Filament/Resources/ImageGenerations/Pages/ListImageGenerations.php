<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImageGenerations\Pages;

use App\Filament\Resources\ImageGenerations\ImageGenerationResource;
use Filament\Resources\Pages\ListRecords;

class ListImageGenerations extends ListRecords
{
    protected static string $resource = ImageGenerationResource::class;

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

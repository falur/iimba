<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioGenerations\Pages;

use App\Filament\Resources\AudioGenerations\AudioGenerationResource;
use Filament\Resources\Pages\ViewRecord;

/**
 * Карточка генерации: текст, голос, результат и деньги. Изменить генерацию
 * нельзя — страница только показывает.
 */
class ViewAudioGeneration extends ViewRecord
{
    protected static string $resource = AudioGenerationResource::class;

    /**
     * @return array<int, never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}

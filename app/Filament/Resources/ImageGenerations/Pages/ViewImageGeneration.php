<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImageGenerations\Pages;

use App\Filament\Resources\ImageGenerations\ImageGenerationResource;
use Filament\Resources\Pages\ViewRecord;

/**
 * Карточка генерации: параметры, промпт, результат и деньги. Изменить
 * генерацию нельзя — страница только показывает.
 */
class ViewImageGeneration extends ViewRecord
{
    protected static string $resource = ImageGenerationResource::class;

    /**
     * @return array<int, never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}

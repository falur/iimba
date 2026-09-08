<?php

declare(strict_types=1);

namespace App\Filament\Resources\VideoGenerations\Pages;

use App\Filament\Resources\VideoGenerations\VideoGenerationResource;
use Filament\Resources\Pages\ViewRecord;

/**
 * Карточка генерации: параметры, промпт, результат и деньги. Изменить
 * генерацию нельзя — страница только показывает.
 */
class ViewVideoGeneration extends ViewRecord
{
    protected static string $resource = VideoGenerationResource::class;

    /**
     * @return array<int, never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}

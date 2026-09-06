<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImageModels\Pages;

use App\Filament\Resources\ImageModels\ImageModelResource;
use Filament\Resources\Pages\EditRecord;

class EditImageModel extends EditRecord
{
    protected static string $resource = ImageModelResource::class;

    /**
     * Удаление модели из административной части недоступно: генерации на ней
     * остаются доступными для чтения.
     *
     * @return array<int, never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
